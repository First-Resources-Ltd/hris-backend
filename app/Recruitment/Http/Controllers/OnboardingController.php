<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\OfferingStatus;
use App\Recruitment\Enums\OnboardingStatus;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Http\Requests\OnboardingCancelRequest;
use App\Recruitment\Http\Requests\OnboardingLetterRequest;
use App\Recruitment\Http\Requests\OnboardingPkwttRequest;
use App\Recruitment\Http\Requests\OnboardingRequest;
use App\Recruitment\Models\MstSuratPerusahaanModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnOnboardingModel;
use App\Recruitment\Models\TrnJobVacancyModel;
use App\Recruitment\Models\TrnTalentRequestModel;
use App\Recruitment\Support\CandidatePool;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\HrisPreview;
use App\Recruitment\Support\HrisTransfer;
use App\Recruitment\Support\OnboardingFinalizer;
use App\Recruitment\Support\OfferingRoles;
use App\Recruitment\Support\RecruiterScope;
use App\Recruitment\Support\TalentRequest;
use App\Recruitment\Support\Terbilang;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Onboarding for HR (trn_onboarding): once the offer is signed and approved, C&B checks the join date and presses
 * Posting, which fixes the employee number (NIK); HR issues the PKWT/PKWTT letter. Posting does not write mst_biodata and
 * the transfer to the HRIS employee module, the emails and rehire are not built yet.
 *
 * TODO: like the offering, any HR login may act until the C&B / VP HR settings in config/recruitment.php are filled in.
 */
class OnboardingController extends BaseController
{
	/** The 422 shape used by the other steps: what is still missing. */
	private function incomplete(string $message, array $missing)
	{
		return response()->json(['success' => false, 'message' => $message, 'data' => ['missing' => $missing]], 422);
	}

	/** Why nothing can change for a candidate whose process is over (failed or withdrawn), or null. */
	private function finished(TrnCandidateModel $candidate): ?string
	{
		return in_array($candidate->status_rekrutmen, [RecruitmentStatus::Failed, RecruitmentStatus::Withdrawn], true)
			? "A candidate who is {$candidate->status_rekrutmen->value} can no longer change their onboarding." : null;
	}

	/**
	 * Why Accept (post) is not possible now, as reason codes; empty = the button can be active. It is the gate of the date, the person
	 * and the PTK: the terms and the cost are still checked by Accept itself (422 {missing}). $mayAct = the caller is payroll
	 * (RecruiterScope::passesOnboarding, 2026-11-26); cost_not_submitted = the recruiter has not handed the onboarding over.
	 */
	private function acceptBlockers(TrnOnboardingModel $onboarding, bool $mayAct, bool $otherPosted): array
	{
		if (!$onboarding->isDraft()) return ['not_draft'];

		$blockers = [];
		if ($this->finished($onboarding->candidate)) $blockers[] = 'process_over';
		if (!$mayAct) $blockers[] = 'not_payroll';
		if ($onboarding->cost_submitted_at === null) $blockers[] = 'cost_not_submitted';
		if ($onboarding->id_offering !== null && $onboarding->offering->status !== OfferingStatus::Passed) $blockers[] = 'offering_not_passed';
		$joinDate = $onboarding->tanggal_bergabung?->toDateString();
		if (!$joinDate) {
			$blockers[] = 'join_date_missing';
		} elseif ($joinDate > now(resolve('app_timezone'))->toDateString()) {
			$blockers[] = 'join_date_not_reached';
		}
		if ($otherPosted) $blockers[] = 'ptk_already_has_posted';

		return $blockers;
	}

	/** The onboarding with its reason, whether Accept is possible and the other steps of the candidate that have not passed yet (a warning only). */
	/**
	 * What is wrong with the onboarding once [$changes] are applied to [$onboarding] (null = a new one): the start date before the
	 * join date, a last SPT income with only some of its three fields, or a probation on an employee who is not Permanent.
	 */
	private function payrollProblem(?TrnOnboardingModel $onboarding, array $changes): ?string
	{
		$value = function (string $field) use ($onboarding, $changes) {
			$v = array_key_exists($field, $changes) ? $changes[$field] : $onboarding?->{$field};
			return $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
		};
		$join = $value('tanggal_bergabung');
		$start = $value('tanggal_mulai');
		if ($join !== null && $start !== null && $start < $join) return "The start date ($start) cannot be before the join date ($join).";
		$spt = array_filter(TrnOnboardingModel::SPT, fn($field) => $value($field) !== null && $value($field) !== '');
		if ($spt && count($spt) < count(TrnOnboardingModel::SPT)) return 'The last SPT income needs the SPT process date, SPT 13 and SPT 18 together, or none of them.';
		$type = $onboarding?->id_offering !== null ? null : $value('kode_tipe_karyawan');
		if ((int) $value('masa_percobaan_bulan') > 0 && $type !== null && $type !== 'PMN') return 'A probation is only for a Permanent employee.';

		return null;
	}

	private function present(TrnOnboardingModel $onboarding, Request $request): array
	{
		$onboarding->refresh()->load('alasan');
		$pending = collect($onboarding->candidate->stepsWithProgress())
			->filter(fn($row) => $row['tahapan'] !== RecruitmentStep::Onboarding && $row['progress'] !== StepProgress::Passed)
			->map(fn($row) => $row['tahapan']->value)->values();
		$mayAct = resolve(RecruiterScope::class)->passesOnboarding($request);
		$blockers = $this->acceptBlockers($onboarding, $mayAct, OnboardingFinalizer::otherPostedOfPtk($onboarding));

		// the employee type the letter and HRIS use, and whether the bulk PKWTT has closed the PTK (the card's Generate PKWTT)
		$type = $onboarding->terms()->kode_tipe_karyawan;
		// the HRIS data Pass needs (the same checks as post()): the checklist ticks "HRIS data complete" when this is empty
		$dataMissing = array_values(array_filter([
			$onboarding->tanggal_bergabung === null ? 'tanggal_bergabung' : null,
			$type === null ? 'kode_tipe_karyawan' : null,
			HrisTransfer::emergencyContactOk($onboarding->candidate->detail) ? null : 'emergency_contact',
		]));
		$dataProblem = $this->payrollProblem($onboarding, []);

		return [...$onboarding->makeHidden(['candidate', 'offering'])->toArray(), 'langkah_belum_lulus' => $pending, 'can_accept' => !$blockers, 'accept_blockers' => $blockers,
			'tipe_karyawan' => $type, 'pkwtt' => $type !== null && !TrnOnboardingModel::isFixedTerm($type),
			'jenis_kontrak' => $type === null ? null : (TrnOnboardingModel::isFixedTerm($type) ? 'PKWT' : 'PKWTT'), 'ptk_closed' => OnboardingFinalizer::ptkClosed($onboarding),
			'hris_data_missing' => $dataMissing, 'hris_data_problem' => $dataProblem];
	}

	/**
	 * POST /candidates/{kode}/onboarding {tanggal_bergabung?, + the terms} — opens a draft. The step must be in
	 * the candidate's process, the candidate in process, every earlier stage passed (409 {missing}: onboarding is the last stage,
	 * so the offering must have passed) and no draft or posted onboarding open.
	 * The join date updated at the MCU step (trn_candidate.tanggal_bergabung_mcu) wins over the offer's.
	 * With `offering` on the step list the latest offering must be open or passed and the join date comes from it (Posting
	 * waits for it to pass). Without it there is no offer: the join date and the terms are typed here or later by PATCH.
	 */
	public function store(OnboardingRequest $request, TrnCandidateModel $candidate)
	{
		if (!$candidate->hasStep(RecruitmentStep::Onboarding)) {
			return $this->jsonFalse("The onboarding is not in this candidate's process.", 409);
		}
		if (!$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot get an onboarding.", 409);
		}
		// onboarding is the last stage: every other step (the offering too) must have passed
		if ($response = $this->stepNotOpen($candidate, RecruitmentStep::Onboarding)) return $response;
		$offering = null;
		if ($candidate->hasStep(RecruitmentStep::Offering)) {
			$offering = $candidate->latestOffering();
			$passedByHr = $candidate->steps()->where('tahapan', RecruitmentStep::Offering->value)->value('hasil') === StepProgress::Passed->value;
			if ($passedByHr && $offering?->status !== OfferingStatus::Passed) {
				// HR passed the offering step without a finished offer: no offer behind it, the terms are typed here
				$offering = null;
			} elseif (!in_array($offering?->status, [OfferingStatus::Open, OfferingStatus::Passed], true)) {
				// an open offering is enough to start a draft; Posting still waits for it to pass
				return $this->jsonFalse('The candidate needs an open or passed offering before an onboarding can start.', 409);
			}
		}

		$data = $request->validated();
		// an offer's join date that has passed is not taken over: HR types a new one in the same request
		$joinDate = array_key_exists('tanggal_bergabung', $data) ? $data['tanggal_bergabung'] : ($candidate->tanggal_bergabung_mcu?->toDateString() ?? $offering?->latestProposal()?->tanggal_bergabung?->toDateString());
		if ($joinDate !== null && $joinDate < now(resolve('app_timezone'))->toDateString()) {
			return $this->jsonFalse(['message' => "The join date ($joinDate) is before today: send a new tanggal_bergabung.", 'data' => ['reason' => 'join_date_passed', 'tanggal_bergabung' => $joinDate]], 409);
		}
		$terms = $offering ? [] : Arr::only($data, TrnOnboardingModel::TERMS);
		if ($problem = $this->payrollProblem(null, ['tanggal_bergabung' => $joinDate] + $terms + Arr::only($data, TrnOnboardingModel::PAYROLL))) return $this->jsonFalse($problem, 422);
		$nik = $this->nik($request);
		$onboarding = DB::transaction(function () use ($candidate, $offering, $data, $nik) {
			// the candidate row is the lock that keeps two HR users from opening two onboardings
			TrnCandidateModel::where('kode', $candidate->kode)->lockForUpdate()->first();
			if ($candidate->onboardings()->whereIn('status', [OnboardingStatus::Draft->value, OnboardingStatus::Posted->value])->exists()) return null;

			$fields = [
				'id_offering' => $offering?->id,
				'status' => OnboardingStatus::Draft,
				'tanggal_bergabung' => ($candidate->tanggal_bergabung_mcu?->toDateString() ?? $offering?->latestProposal()?->tanggal_bergabung?->toDateString()),
				'created_by' => $nik,
				'updated_by' => $nik,
			];
			// typed values win; the terms are only kept when there is no offer to read them from
			if (array_key_exists('tanggal_bergabung', $data)) $fields['tanggal_bergabung'] = $data['tanggal_bergabung'];
			if (!$offering) $fields += Arr::only($data, TrnOnboardingModel::TERMS);
			$fields += Arr::only($data, TrnOnboardingModel::PAYROLL);

			$onboarding = $candidate->onboardings()->create($fields);
			CandidateHistory::log($candidate, CandidateAction::OnboardingOpened, RecruitmentStep::Onboarding, ['reference' => $onboarding->id]);
			$candidate->recalculateRecruitmentStatus($nik);

			return $onboarding;
		});
		if (!$onboarding) return $this->jsonFalse('This candidate already has an open onboarding.', 409);

		return $this->jsonTrue(['data' => $this->present($onboarding, $request), 'message' => 'Onboarding started successfully.']);
	}

	/**
	 * GET /onboardings?status=draft|posted&search=&per_page= — the candidates in onboarding (draft = waiting for Accept, posted =
	 * accepted), newest first. Each row has the join date, the contract kind, the letter, whether the PTK is closed, the HRIS draft and
	 * `can_accept` with its `accept_blockers`. Open to any HR login.
	 */
	public function index(Request $request)
	{
		$status = $request->query('status');
		$statuses = in_array($status, [OnboardingStatus::Draft->value, OnboardingStatus::Posted->value], true) ? [$status] : [OnboardingStatus::Draft->value, OnboardingStatus::Posted->value];
		$search = trim((string) $request->query('search', ''));

		$page = TrnOnboardingModel::with(['candidate', 'offering'])->whereIn('status', $statuses)
			->when($search !== '', fn($q) => $q->whereHas('candidate', fn($c) => $c->where('kode', 'like', "%$search%")
				->orWhereRaw("CONCAT(nama_depan, ' ', nama_belakang) like ?", ["%$search%"])))
			->orderByDesc('id')->paginate($this->perPage($request));

		$scope = resolve(RecruiterScope::class);
		$ptks =$page->getCollection()->map(fn($row) => $row->candidate->kode_talent_request)->filter()->unique()->values();
		$recruiters = TrnJobVacancyModel::whereIn('kode_talent_request', $ptks)->pluck('nik_recruiter', 'kode_talent_request');
		$closed = TrnTalentRequestModel::whereIn('kode', $ptks)->whereNotNull('closed_at')->pluck('kode')->flip();
		// the posted onboardings of these PTKs: [ptk => [onboarding ids]], to tell whether another candidate was accepted
		$posted = TrnOnboardingModel::with('candidate:kode,kode_talent_request')->where('status', OnboardingStatus::Posted->value)
			->whereIn('kode_candidate', TrnCandidateModel::whereIn('kode_talent_request', $ptks)->select('kode'))->get()
			->groupBy(fn($row) => $row->candidate->kode_talent_request)->map(fn($rows) => $rows->pluck('id')->all());

		$rows = $page->getCollection()->map(function (TrnOnboardingModel $row) use ($request, $scope, $recruiters, $closed, $posted) {
			$candidate = $row->candidate;
			$ptk = $candidate->kode_talent_request;
			$type = $row->terms()->kode_tipe_karyawan;
			$otherPosted = $ptk !== null && collect($posted[$ptk] ?? [])->contains(fn($id) => $id !== $row->id);
			$blockers = $this->acceptBlockers($row, $scope->passesOnboarding($request), $otherPosted);

			return [
				'id' => $row->id,
				'kode_candidate' => $row->kode_candidate,
				'nama' => $candidate->fullName(),
				'status' => $row->status,
				'kode_talent_request' => $ptk,
				'ptk_closed' => $ptk === null ? null : isset($closed[$ptk]),
				'tanggal_bergabung' => $row->tanggal_bergabung?->format('Y-m-d'),
				'posted_at' => $row->posted_at?->format('Y-m-d H:i:s'),
				'kode_tipe_karyawan' => $type,
				'jenis_kontrak' => $type ? (TrnOnboardingModel::isFixedTerm($type) ? 'PKWT' : 'PKWTT') : null,
				'nomor_surat' => $row->nomor_surat,
				'tanggal_surat' => $row->tanggal_surat?->format('Y-m-d'),
				'hris_draft_id' => $row->hris_draft_id,
				'transferred_at' => $row->transferred_at?->format('Y-m-d H:i:s'),
				'can_accept' => !$blockers,
				'accept_blockers' => $blockers,
			];
		})->values();

		return $this->jsonTrue([
			'data' => $rows,
			'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
		]);
	}

	/**
	 * POST /onboardings/pkwtt {onboarding_ids?: [int]} — gives the contract letter to the accepted candidates (PKWTT for PMN / PRB, PKWT
	 * for the other employee types since 2026-11-26), one by one: the letter (a
	 * generated number), then the close of the candidate's PTK, then the send to api-hris (spec 2026-11-21-onboarding-bulk-pkwtt-design).
	 * No ids = every posted onboarding, at most `recruitment.pkwtt_bulk_max` (`remaining` says how many are left); more ids than that is
	 * 422. Each row is its own piece of work and a failure keeps what was done before it (the letter, the closed PTK), so the same call
	 * again finishes what is missing: a step already done is `skipped`. A row is skipped (nothing done) when it is not posted
	 * (`not_posted`), its candidate's process is over (`process_over`), the caller is neither payroll (post_onboarding), its PTK's recruiter nor a manager with
	 * recruitment_process.post_any (`not_recruiter`). It fails with `letter_incomplete` (data missing), `hris_rejected`,
	 * `hris_unreachable` or `error`. Answer: 200 with {summary: {done, skipped, failed}, rows: [...]}.
	 */
	public function generatePkwtt(OnboardingPkwttRequest $request)
	{
		$max = (int) config('recruitment.pkwtt_bulk_max');
		$ids = $request->validated('onboarding_ids');
		if ($ids !== null && count($ids) > $max) return $this->jsonFalse("At most $max onboardings in one call.", 422);

		$query = TrnOnboardingModel::with(['candidate', 'offering'])->orderBy('id');
		$remaining = 0;
		if ($ids !== null) {
			$query->whereIn('id', $ids);
		} else {
			$query->where('status', OnboardingStatus::Posted->value);
			$remaining = max(0, (clone $query)->count() - $max);
			$query->limit($max);
		}
		$user = $this->nik($request);
		$token = (string) $request->bearerToken();

		$recruiters = [];
		$scope = resolve(RecruiterScope::class);
		$rows = $query->get()->map(function (TrnOnboardingModel $onboarding) use ($request, $scope, $user, $token, &$recruiters) {
			$ptk = $onboarding->candidate->kode_talent_request;
			if ($ptk !== null && !array_key_exists($ptk, $recruiters)) $recruiters[$ptk] = TalentRequest::recruiterOf($ptk);

			return $this->pkwttRow($onboarding, $user, $token, $scope->passesOnboarding($request) || $scope->mayActAsRecruiter($request, $ptk !== null ? $recruiters[$ptk] : null));
		});
		if ($ids !== null) {
			foreach (array_diff($ids, $rows->pluck('onboarding_id')->all()) as $missing) {
				$rows->push(['onboarding_id' => $missing, 'kode_candidate' => null, 'result' => 'skipped', 'reason' => 'not_found', 'steps' => null]);
			}
		}

		return $this->jsonTrue(['data' => [
			'summary' => ['done' => $rows->where('result', 'done')->count(), 'skipped' => $rows->where('result', 'skipped')->count(), 'failed' => $rows->where('result', 'failed')->count()],
			'remaining' => $remaining,
			'rows' => $rows->values(),
		]]);
	}

	/** One row of the bulk PKWTT: the three steps in order, each its own piece of work. */
	private function pkwttRow(TrnOnboardingModel $onboarding, ?string $user, string $token, bool $mayAct): array
	{
		$row = ['onboarding_id' => $onboarding->id, 'kode_candidate' => $onboarding->kode_candidate, 'result' => 'skipped', 'reason' => null,
			'steps' => ['letter' => null, 'ptk' => null, 'hris' => null]];
		$skip = fn(string $reason) => [...$row, 'reason' => $reason, 'steps' => null];

		if ($onboarding->status !== OnboardingStatus::Posted) return $skip('not_posted');
		if ($this->finished($onboarding->candidate)) return $skip('process_over');
		if (!$mayAct) return $skip('not_recruiter');
		$type = $onboarding->terms()->kode_tipe_karyawan;

		try {
			// 1. the letter
			if ($onboarding->nomor_surat !== null) {
				$row['steps']['letter'] = 'skipped';
			} elseif ($missing = OnboardingFinalizer::letterMissing($onboarding)) {
				return [...$row, 'result' => 'failed', 'reason' => 'letter_incomplete', 'steps' => [...$row['steps'], 'letter' => 'failed'], 'missing' => $missing];
			} else {
				OnboardingFinalizer::issueLetter($onboarding, null, $user);
				$onboarding->refresh();
				$row['steps']['letter'] = 'done';
			}

			// 2. the PTK
			if (OnboardingFinalizer::ptkClosed($onboarding)) {
				$row['steps']['ptk'] = 'skipped';
			} else {
				OnboardingFinalizer::closeTalentRequestNow($onboarding->candidate, $user);
				$row['steps']['ptk'] = 'done';
			}

			// 3. HRIS
			if ($onboarding->hris_draft_id !== null) {
				$row['steps']['hris'] = 'skipped';
			} else {
				$sent = OnboardingFinalizer::sendToHris($onboarding, $token, $user);
				if (isset($sent['failure'])) {
					return [...$row, 'result' => 'failed', 'reason' => $sent['failure']['reason'] ?? 'hris_failed', 'steps' => [...$row['steps'], 'hris' => 'failed'],
						'message' => $sent['failure']['message'], 'errors' => $sent['failure']['data'] ?? null];
				}
				$row['steps']['hris'] = 'done';
				$row['hris_draft_id'] = $sent['draft_id'];
			}
		} catch (\Throwable $e) {
			report($e);

			return [...$row, 'result' => 'failed', 'reason' => 'error', 'message' => $e->getMessage()];
		}

		$row['result'] = in_array('done', $row['steps'], true) ? 'done' : 'skipped';
		if ($row['result'] === 'skipped') $row['reason'] = 'already_done';

		return $row;
	}

	/** GET /candidates/{kode}/onboarding — the latest attempt; 404 when there is none. */
	public function forCandidate(Request $request, TrnCandidateModel $candidate)
	{
		$onboarding = $candidate->latestOnboarding();
		// no Open Onboarding button (UAT 2026-11-26): the draft opens itself once the step is open
		if (!$onboarding || !$onboarding->status->isOpen()) $onboarding = $this->autoOpen($request, $candidate) ?? $onboarding;
		if (!$onboarding) return $this->jsonFalse('This candidate has no onboarding yet.', 404);

		return $this->jsonTrue(['data' => $this->present($onboarding, $request)]);
	}

	/**
	 * Opens the draft onboarding by itself when the step is open: the candidate in process, every earlier step passed, the offering
	 * (when on the process) passed, and no draft or posted onboarding. The join date comes from the MCU step or the offer (a past one
	 * is kept: payroll changes it on the card, and Pass needs today >= join date anyway); without an offering the terms are typed later
	 * with Edit Terms. Null when it cannot open.
	 */
	private function autoOpen(Request $request, TrnCandidateModel $candidate): ?TrnOnboardingModel
	{
		if (!$candidate->hasStep(RecruitmentStep::Onboarding) || !$candidate->isInProcess()) return null;
		if ($candidate->stepBlockers(RecruitmentStep::Onboarding)) return null;
		$offering = null;
		if ($candidate->hasStep(RecruitmentStep::Offering)) {
			$offering = $candidate->latestOffering();
			// HR passed the offering step without a finished offer: no offer behind it, the terms are typed on the onboarding
			if ($offering?->status !== OfferingStatus::Passed) $offering = null;
		}
		$nik = $this->nik($request);

		return DB::transaction(function () use ($candidate, $offering, $nik) {
			TrnCandidateModel::where('kode', $candidate->kode)->lockForUpdate()->first();
			if ($candidate->onboardings()->whereIn('status', [OnboardingStatus::Draft->value, OnboardingStatus::Posted->value])->exists()) return null;

			$onboarding = $candidate->onboardings()->create([
				'id_offering' => $offering?->id,
				'status' => OnboardingStatus::Draft,
				'tanggal_bergabung' => $candidate->tanggal_bergabung_mcu?->toDateString() ?? $offering?->latestProposal()?->tanggal_bergabung?->toDateString(),
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			CandidateHistory::log($candidate, CandidateAction::OnboardingOpened, RecruitmentStep::Onboarding, ['reference' => $onboarding->id, 'quiet' => true]);
			$candidate->recalculateRecruitmentStatus($nik);

			return $onboarding;
		});
	}

	/** GET /onboardings/{id} */
	public function show(Request $request, TrnOnboardingModel $onboarding)
	{
		return $this->jsonTrue(['data' => $this->present($onboarding, $request)]);
	}

	/** PATCH /onboardings/{id} {tanggal_bergabung?, + the terms when there is no offering} — only while draft. */
	public function update(OnboardingRequest $request, TrnOnboardingModel $onboarding)
	{
		$data = $request->validated();
		// a posted onboarding keeps its join date and terms; payroll may still fix the HRIS fields until it is sent
		$payrollOnly = !Arr::hasAny($data, [...TrnOnboardingModel::TERMS, 'tanggal_bergabung']);
		$open = $onboarding->isDraft() || ($payrollOnly && $onboarding->status === OnboardingStatus::Posted);
		if (!$open) {
			return $this->jsonFalse("An onboarding that is {$onboarding->status->value} can no longer change.", 409);
		}
		if ($onboarding->hris_draft_id !== null) {
			return $this->jsonFalse("This onboarding was sent to HRIS (draft {$onboarding->hris_draft_id}): change the data in HRIS.", 409);
		}
		if ($reason = $this->finished($onboarding->candidate)) return $this->jsonFalse($reason, 409);

		if ($onboarding->id_offering !== null && Arr::hasAny($data, TrnOnboardingModel::TERMS)) {
			return $this->jsonFalse('The terms of this onboarding come from the offering and cannot be typed here.', 409);
		}
		$changes = Arr::only($data, [...TrnOnboardingModel::TERMS, ...TrnOnboardingModel::PAYROLL]);
		if (array_key_exists('tanggal_bergabung', $data)) $changes['tanggal_bergabung'] = $data['tanggal_bergabung'];
		if ($problem = $this->payrollProblem($onboarding, $changes)) return $this->jsonFalse($problem, 422);
		$onboarding->update($changes + ['updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $this->present($onboarding, $request), 'message' => 'Onboarding updated successfully.']);
	}

	/**
	 * POST /onboardings/{id}/post {tanggal_bergabung?, + the terms when there is no offering} — Accept: draft → posted. Only the PTK's
	 * recruiter or a manager with recruitment_process.post_any may (403; any HR login when the PTK has none), only when the join date has come (today >= join date, else 409
	 * {reason: join_date_not_reached}; the user's call, 2026-11-21, replacing the 2026-11-15 rule that refused a past date) and only
	 * while no other candidate of the PTK is posted (409 {reason: ptk_already_has_posted}). It closes the PTK (2026-11-26, before that the
	 * bulk PKWTT did): the PTK is complete and its other candidates in process fail. No NIK: HRIS gives it (the user's call, 2026-11-06). 422 when the join date or the offer's
	 * employee type is missing.
	 */
	public function post(OnboardingRequest $request, TrnOnboardingModel $onboarding)
	{
		if (!$onboarding->isDraft()) {
			return $this->jsonFalse("An onboarding that is {$onboarding->status->value} cannot be posted.", 409);
		}
		if ($reason = $this->finished($onboarding->candidate)) return $this->jsonFalse($reason, 409);
		if (!resolve(RecruiterScope::class)->passesOnboarding($request)) return $this->jsonFalse('Only payroll (recruitment_process.post_onboarding) can pass the onboarding.', 403);
		if ($onboarding->id_offering !== null && $onboarding->offering->status !== OfferingStatus::Passed) {
			return $this->jsonFalse('The offering has not passed yet: the signed offer letter must be approved before Posting.', 409);
		}
		if ($onboarding->cost_submitted_at === null) {
			return $this->jsonFalse(['message' => 'The recruiter has not submitted the recruitment cost yet.', 'data' => ['reason' => 'cost_not_submitted']], 409);
		}

		$data = $request->validated();
		// terms typed with Posting are kept (no offering only), like a PATCH just before it
		$typed = Arr::only($data, TrnOnboardingModel::TERMS);
		if ($typed && $onboarding->id_offering !== null) {
			return $this->jsonFalse('The terms of this onboarding come from the offering and cannot be typed here.', 409);
		}
		$joinDate = array_key_exists('tanggal_bergabung', $data) ? $data['tanggal_bergabung'] : $onboarding->tanggal_bergabung?->toDateString();
		$typed += Arr::only($data, TrnOnboardingModel::PAYROLL);
		if ($problem = $this->payrollProblem($onboarding, ['tanggal_bergabung' => $joinDate] + $typed)) return $this->jsonFalse($problem, 422);
		$missing = [];
		if (!$joinDate) $missing[] = 'tanggal_bergabung';
		if (!($typed['kode_tipe_karyawan'] ?? $onboarding->terms()->kode_tipe_karyawan)) $missing[] = 'kode_tipe_karyawan';
		if (\App\Recruitment\Support\CandidateCosts::missing($onboarding->candidate, RecruitmentStep::Onboarding)) $missing[] = 'recruitment_cost';
		// HRIS takes the emergency contact only with ayah / ibu / istri / anak (UAT 2026-11-30): fix the candidate's data first
		if (!HrisTransfer::emergencyContactOk($onboarding->candidate->detail)) $missing[] = 'emergency_contact';
		if ($missing) return $this->incomplete('The onboarding is incomplete.', $missing);
		// Accept waits for the join date (the user's call, 2026-11-21)
		if ($joinDate > now(resolve('app_timezone'))->toDateString()) {
			return $this->jsonFalse(['message' => "The join date ($joinDate) has not come yet: Accept is possible from that day.", 'data' => ['reason' => 'join_date_not_reached', 'tanggal_bergabung' => $joinDate]], 409);
		}
		// one person per PTK: a second Accept would be failed when the first one closes the PTK
		if (OnboardingFinalizer::otherPostedOfPtk($onboarding)) {
			return $this->jsonFalse(['message' => 'Another candidate of this PTK is already accepted.', 'data' => ['reason' => 'ptk_already_has_posted']], 409);
		}

		$user = $this->nik($request);
		// Pass = send to HRIS (the user's call, 2026-11-26): the typed values are saved first so the HRIS body reads them, and the
		// onboarding becomes posted only once HRIS has made the draft
		if ($typed || $joinDate !== $onboarding->tanggal_bergabung?->toDateString()) {
			$onboarding->update($typed + ['tanggal_bergabung' => $joinDate, 'updated_by' => $user]);
		}
		$sent = [];
		if ($onboarding->hris_draft_id === null) {
			$sent = OnboardingFinalizer::sendToHris($onboarding->refresh(), (string) $request->bearerToken(), $user);
			if (isset($sent['failure'])) return $this->failureResponse($sent['failure']);
		}

		DB::transaction(function () use ($onboarding, $user) {
			TrnOnboardingModel::whereKey($onboarding->id)->lockForUpdate()->firstOrFail();
			TrnCandidateModel::where('kode', $onboarding->kode_candidate)->lockForUpdate()->first();

			$onboarding->update(['status' => OnboardingStatus::Posted, 'posted_at' => now(resolve('app_timezone')), 'updated_by' => $user]);
			CandidateHistory::log($onboarding->candidate, CandidateAction::OnboardingPosted, RecruitmentStep::Onboarding, ['reference' => $onboarding->id]);
			$onboarding->candidate->recalculateRecruitmentStatus($user);
			// Pass completes the PTK (the user's call, 2026-11-26): closed, no longer advertised, its other candidates in process fail;
			// the requester and approvers see it closed in MSS with each candidate's result
			OnboardingFinalizer::closeTalentRequest($onboarding->candidate, $user);
		});

		return $this->jsonTrue(['data' => [...$this->present($onboarding, $request), 'dilewati' => $sent['dilewati'] ?? []], 'message' => 'Onboarding passed and sent to HRIS as a new employee draft.']);
	}

	/**
	 * POST /onboardings/{id}/cost-submit — the recruiter hands the onboarding to payroll: the onboarding costs are done (0 when nothing
	 * was spent). Every required onboarding cost item needs an amount (422 {missing}). The costs are locked until Reopen Cost.
	 */
	public function submitCost(Request $request, TrnOnboardingModel $onboarding)
	{
		if (!$onboarding->isDraft()) return $this->jsonFalse("An onboarding that is {$onboarding->status->value} cannot change its costs.", 409);
		if ($reason = $this->finished($onboarding->candidate)) return $this->jsonFalse($reason, 409);
		if ($onboarding->cost_submitted_at !== null) return $this->jsonFalse('The recruitment cost is already submitted.', 409);
		if ($missing = \App\Recruitment\Support\CandidateCosts::missing($onboarding->candidate, RecruitmentStep::Onboarding)) {
			return $this->incomplete('Fill every required cost first (0 when nothing was spent).', $missing);
		}

		$user = $this->nik($request);
		DB::transaction(function () use ($onboarding, $user) {
			$onboarding->update(['cost_submitted_at' => now(resolve('app_timezone')), 'cost_submitted_by' => $user, 'updated_by' => $user]);
			CandidateHistory::log($onboarding->candidate, CandidateAction::CostRecorded, RecruitmentStep::Onboarding, [
				'from' => null, 'to' => null, 'note' => 'Recruitment cost submitted to payroll', 'reference' => $onboarding->id,
			]);
		});

		return $this->jsonTrue(['data' => $this->present($onboarding, $request), 'message' => 'Recruitment cost submitted: payroll can continue.']);
	}

	/** POST /onboardings/{id}/cost-reopen — the recruiter changes the onboarding costs again (draft onboarding only). */
	public function reopenCost(Request $request, TrnOnboardingModel $onboarding)
	{
		if (!$onboarding->isDraft()) return $this->jsonFalse("An onboarding that is {$onboarding->status->value} cannot change its costs.", 409);
		if ($reason = $this->finished($onboarding->candidate)) return $this->jsonFalse($reason, 409);
		if ($onboarding->cost_submitted_at === null) return $this->jsonFalse('The recruitment cost is not submitted.', 409);

		$user = $this->nik($request);
		DB::transaction(function () use ($onboarding, $user) {
			$onboarding->update(['cost_submitted_at' => null, 'cost_submitted_by' => null, 'updated_by' => $user]);
			CandidateHistory::log($onboarding->candidate, CandidateAction::CostRecorded, RecruitmentStep::Onboarding, [
				'from' => null, 'to' => null, 'note' => 'Recruitment cost reopened', 'reference' => $onboarding->id,
			]);
		});

		return $this->jsonTrue(['data' => $this->present($onboarding, $request), 'message' => 'Recruitment cost reopened.']);
	}

	/**
	 * POST /onboardings/{id}/reject {kode_alasan, catatan?} — the Fail of the onboarding step, like the other steps' Fail: the
	 * candidate does not join (or does not show up after Pass). The draft or posted onboarding becomes failed, the candidate fails,
	 * and a posted one opens the PTK again. There is no cancel (UAT 2026-11-26): Fail is a reject. 409 once sent to HRIS.
	 */
	public function reject(OnboardingCancelRequest $request, TrnOnboardingModel $onboarding)
	{
		if (!$onboarding->status->isOpen()) {
			return $this->jsonFalse("An onboarding that is {$onboarding->status->value} cannot be rejected.", 409);
		}
		if ($reason = $this->finished($onboarding->candidate)) return $this->jsonFalse($reason, 409);
		if ($onboarding->hris_draft_id !== null) {
			return $this->jsonFalse("This onboarding was sent to HRIS (draft {$onboarding->hris_draft_id}): cancel the draft in HRIS first.", 409);
		}
		if (!resolve(RecruiterScope::class)->failsOnboarding($request)) return $this->jsonFalse('Only payroll (recruitment_process.cancel_onboarding) can fail the onboarding.', 403);

		$user = $this->nik($request);
		DB::transaction(function () use ($request, $onboarding, $user) {
			$wasPosted = $onboarding->status === OnboardingStatus::Posted;
			$onboarding->update([
				'status' => OnboardingStatus::Failed,
				'kode_alasan' => $request->validated('kode_alasan'),
				'catatan' => $request->validated('catatan'),
				'closed_at' => now(resolve('app_timezone')),
				'updated_by' => $user,
			]);
			CandidateHistory::log($onboarding->candidate, CandidateAction::OnboardingFailed, RecruitmentStep::Onboarding, [
				'reference' => $onboarding->id, 'reason' => $request->validated('kode_alasan'), 'note' => $request->validated('catatan'),
			]);
			$onboarding->candidate->recalculateRecruitmentStatus($user);
			if ($wasPosted) OnboardingFinalizer::reopenTalentRequest($onboarding->candidate->kode_talent_request, $user);
			CandidatePool::fromChoice($request->validated('pool'), $onboarding->candidate, $request->validated('kode_alasan'), $request->validated('catatan'), $user, $request->validated('kode_alasan_pool'), $request->validated('catatan_pool'));
		});

		return $this->jsonTrue(['data' => $this->present($onboarding, $request), 'message' => 'The candidate failed the onboarding.' . CandidatePool::message($request->validated('pool'))]);
	}

	/**
	 * POST /onboardings/{id}/transfer — sends a posted onboarding to api-hris as a new employee draft; HRIS approves it there.
	 * The HR user's own bearer goes along. The body is checked by HRIS's stage 1 (and stage 2 for the education) first, so a
	 * rejection shows HRIS's errors and stores nothing. 409 not posted, already transferred, or the candidate's process is over;
	 * 422 when HRIS is not configured, a profile value is missing on our side or HRIS rejects the data; 502 when HRIS cannot be
	 * reached (a timeout on the last call may still have made the draft: check in HRIS before sending again).
	 */
	public function transfer(Request $request, TrnOnboardingModel $onboarding)
	{
		if (!config('recruitment.hris_api_url')) return $this->jsonFalse('HRIS is not configured (HRIS_API_URL is empty).', 422);
		if ($onboarding->status !== OnboardingStatus::Posted) {
			return $this->jsonFalse("An onboarding that is {$onboarding->status->value} cannot be sent to HRIS: only a posted one.", 409);
		}
		if ($onboarding->hris_draft_id !== null) {
			return $this->jsonFalse("This onboarding was already sent to HRIS (draft {$onboarding->hris_draft_id}).", 409);
		}
		if ($reason = $this->finished($onboarding->candidate)) return $this->jsonFalse($reason, 409);

		$sent = OnboardingFinalizer::sendToHris($onboarding, (string) $request->bearerToken(), $this->nik($request));
		if (isset($sent['failure'])) return $this->failureResponse($sent['failure']);

		return $this->jsonTrue(['data' => [...$this->present($onboarding, $request), 'dilewati' => $sent['dilewati']], 'message' => 'Sent to HRIS as a new employee draft.']);
	}

	/** The answer for a failure the finalizer returned (`message`, `code`, optional `data`; `reason` is only for the bulk report). */
	private function failureResponse(array $failure)
	{
		return $this->jsonFalse(Arr::only($failure, ['message', 'data']), $failure['code']);
	}

	/**
	 * GET /onboardings/{id}/hris-preview — Confirmation Data (2026-12-04): what Pass would send to HRIS from the saved onboarding, per
	 * section with HRIS's stage checks (validate only), the names of the codes, `missing` (Pass refuses), `dilewati` (left out),
	 * `blockers` (why Pass is not possible now) and `problem`. Nothing is sent or stored. Payroll only, like Pass (403).
	 */
	public function hrisPreview(Request $request, TrnOnboardingModel $onboarding)
	{
		if (!resolve(RecruiterScope::class)->passesOnboarding($request)) return $this->jsonFalse('Only payroll (recruitment_process.post_onboarding) can see the data sent to HRIS.', 403);

		$preview = HrisPreview::build($onboarding, (string) $request->bearerToken());
		$blockers = $this->acceptBlockers($onboarding, true, OnboardingFinalizer::otherPostedOfPtk($onboarding));
		if (!HrisTransfer::emergencyContactOk($onboarding->candidate->detail)) $preview['missing'][] = 'emergency_contact';
		if (\App\Recruitment\Support\CandidateCosts::missing($onboarding->candidate, RecruitmentStep::Onboarding)) $preview['missing'][] = 'recruitment_cost';

		return $this->jsonTrue(['data' => [...$preview, 'blockers' => $blockers, 'problem' => $this->payrollProblem($onboarding, []),
			'hris_draft_id' => $onboarding->hris_draft_id, 'generated_at' => now(resolve('app_timezone'))->format('Y-m-d H:i:s')]]);
	}

	/** GET /onboardings/{id}/hris — the state of the draft in HRIS (open, approved or canceled). 404 before a transfer or when HRIS no longer has it. */
	public function hris(Request $request, TrnOnboardingModel $onboarding)
	{
		if ($onboarding->hris_draft_id === null) return $this->jsonFalse('This onboarding was not sent to HRIS yet.', 404);
		if (!config('recruitment.hris_api_url')) return $this->jsonFalse('HRIS is not configured (HRIS_API_URL is empty).', 422);

		try {
			[$code, $json] = HrisTransfer::send('GET', "/new_employee/{$onboarding->hris_draft_id}", null, (string) $request->bearerToken());
		} catch (ConnectionException $e) {
			return $this->jsonFalse('HRIS could not be reached.', 502);
		}
		if ($code === 400 && ($json['success'] ?? null) === false) return $this->jsonFalse("HRIS no longer has draft {$onboarding->hris_draft_id}.", 404);
		if ($failure = OnboardingFinalizer::hrisFailure($code, $json)) return $this->failureResponse($failure);

		return $this->jsonTrue(['data' => ['hris_draft_id' => $onboarding->hris_draft_id, 'status' => $json['data']['status'] ?? null, 'transferred_at' => $onboarding->transferred_at?->format('Y-m-d H:i:s')]]);
	}

	/**
	 * POST /onboardings/{id}/letter {nomor_spk} — HR issues the PKWT/PKWTT letter, or issues it again (the number is kept
	 * unless a new one is sent, the date is renewed and the revision goes up). Only while draft or posted.
	 * 422 when the offer lacks the employee type, the join date is empty, or a PKWT has no duration.
	 */
	public function issueLetter(OnboardingLetterRequest $request, TrnOnboardingModel $onboarding)
	{
		if (!$onboarding->status->isOpen()) {
			return $this->jsonFalse("An onboarding that is {$onboarding->status->value} cannot get a letter.", 409);
		}
		if ($reason = $this->finished($onboarding->candidate)) return $this->jsonFalse($reason, 409);
		if ($missing = OnboardingFinalizer::letterMissing($onboarding)) return $this->incomplete('The letter needs more data.', $missing);

		OnboardingFinalizer::issueLetter($onboarding, $request->validated('nomor_spk'), $this->nik($request));

		return $this->jsonTrue(['data' => $this->letterContent($onboarding->refresh()), 'message' => 'Contract letter issued successfully.']);
	}

	/** GET /onboardings/{id}/letter — the letter as it reads now; 404 before the first issue. Still readable after a cancel. */
	public function letter(TrnOnboardingModel $onboarding)
	{
		if ($onboarding->nomor_surat === null) return $this->jsonFalse('The letter has not been issued yet.', 404);

		return $this->jsonTrue(['data' => $this->letterContent($onboarding)]);
	}

	/**
	 * GET /onboardings/{id}/letter/pdf — the contract letter as a PDF: PKWTT for PMN / PRB, PKWT for the other types (HR's templates,
	 * App\Recruitment\Support\ContractLetter). Made from the current data with the number given at Generate; 404 before that.
	 */
	public function letterPdf(TrnOnboardingModel $onboarding)
	{
		if ($onboarding->nomor_surat === null) return $this->jsonFalse('The letter has not been issued yet.', 404);

		return \App\Recruitment\Support\ContractLetter::response($this->letterContent($onboarding));
	}

	/** Name of a master row, or null. */
	private function nameOf(string $master, ?string $kode): ?string
	{
		return $kode ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . $master)->where('kode', $kode)->value('nama') : null;
	}

	/**
	 * What the letter says, from current data (only the number, the date and the revision are stored): the offer, the
	 * company details HR keeps in mst_surat_perusahaan, the candidate's profile and the organisation structure.
	 */
	private function letterContent(TrnOnboardingModel $onboarding): array
	{
		$candidate = $onboarding->candidate;
		$proposal = $onboarding->terms();
		$detail = $candidate->detail;
		$prefix = resolve('db_prefix') . resolve('db_hr_master');
		$locale = fn($date) => $date?->copy()->locale('id');

		$fixedTerm = $proposal?->kode_tipe_karyawan ? TrnOnboardingModel::isFixedTerm($proposal->kode_tipe_karyawan) : null;
		// the contract runs from the start date payroll typed (else the join date), like the HRIS draft
		$start = $onboarding->startDate();
		$end = TrnOnboardingModel::contractEnd($start, $proposal?->kode_tipe_karyawan, $proposal?->durasi_kontrak_bulan);

		$company = $proposal?->kode_perusahaan ? DB::table($prefix . 'mst_perusahaan as p')
			->leftJoin((new MstSuratPerusahaanModel)->getTable() . ' as s', 's.kode_perusahaan', '=', 'p.kode')
			->where('p.kode', $proposal->kode_perusahaan)
			->first(['p.kode', 'p.nama', 'p.inisial', 's.alamat', 's.no_kontak', 's.kop']) : null;

		// the signer is the current holder of the VP HR slot (looked up by its position, see OfferingRoles::vpHrSlot)
		$slot = OfferingRoles::vpHrSlot();
		$signerNik = $slot ? (OfferingRoles::holdersOf($slot)[0] ?? null) : null;
		$signer = $signerNik ? DB::table($prefix . 'mst_biodata')->where('nik', $signerNik)->value('nama') : null;

		$superior = $proposal?->nik_atasan ? DB::table($prefix . 'mst_biodata')->where('nik', $proposal->nik_atasan)->first(['nik', 'nama']) : null;
		$level = $this->nameOf('mst_tingkat_jabatan', $proposal?->kode_tingkat_jabatan);
		$position = $this->nameOf('mst_posisi', $proposal?->kode_posisi);

		return [
			'nomor_spk' => $onboarding->nomor_surat,
			'tanggal_pembuatan' => $onboarding->tanggal_surat?->format('Y-m-d'),
			'hari_pembuatan' => $locale($onboarding->tanggal_surat)?->translatedFormat('l'),
			'revisi' => $onboarding->revisi_surat,
			'status' => $onboarding->status,
			'jenis_kontrak' => $fixedTerm === null ? null : ($fixedTerm ? 'PKWT' : 'PKWTT'),
			'tanggal_mulai' => $start?->format('Y-m-d'),
			'tanggal_akhir' => $end?->format('Y-m-d'),
			'tanggal_bergabung' => $onboarding->tanggal_bergabung?->format('Y-m-d'),
			'lama_kontrak_bulan' => $fixedTerm ? ($proposal->durasi_kontrak_bulan ?? null) : null,
			'pihak_pertama' => [
				'nama' => $signer,
				'jabatan' => $signerNik ? OfferingRoles::positionNameOfNik($signerNik) : null,
				'perusahaan' => $company ? ['kode' => $company->kode, 'nama' => $company->nama, 'inisial' => $company->inisial,
					'alamat' => $company->alamat, 'no_kontak' => $company->no_kontak, 'kop' => $company->kop] : null,
				'lokasi_perusahaan' => $this->nameOf('mst_lokasi', $proposal?->kode_lokasi),
				// the city of the work location: the place on the signature line (UAT 2026-11-26)
				'kota' => $proposal?->kode_lokasi ? DB::table($prefix . 'mst_lokasi as l')->join($prefix . 'mst_kota as k', 'k.kode', '=', 'l.kode_kota')
					->where('l.kode', $proposal->kode_lokasi)->value('k.nama') : null,
			],
			'pihak_kedua' => [
				'nik' => $onboarding->nik,
				'nama' => $candidate->fullName(),
				'jenis_kelamin' => $detail?->jenis_kelamin,
				'tempat_lahir' => $this->nameOf('mst_kota', $detail?->tempat_lahir),
				'tanggal_lahir' => $detail?->tanggal_lahir?->format('Y-m-d'),
				'agama' => $this->nameOf('mst_agama', $detail?->kode_agama),
				'alamat' => \App\Recruitment\Support\CandidateAddress::full($detail, 'saat_ini'),
				// the template's "Alamat Tetap": the KTP address, which is the current one when the candidate said they are the same
				'alamat_ktp' => (filled($detail?->alamat_ktp) ? \App\Recruitment\Support\CandidateAddress::full($detail, 'ktp') : null)
					?? \App\Recruitment\Support\CandidateAddress::full($detail, 'saat_ini'),
				'no_ktp' => $detail?->no_identitas,
			],
			// from the C&B proposal's lines when the offer was made from one (TrnOnboardingModel::letterPay)
			'kompensasi' => $onboarding->letterPay(),
			// Pasal VI ayat 3; a PKWT letter has no such clause
			'pemberitahuan_resign' => $fixedTerm === false && config('recruitment.pkwtt_notice_days')
				? ['hari' => (int) config('recruitment.pkwtt_notice_days'), 'terbilang' => Terbilang::of((int) config('recruitment.pkwtt_notice_days'))]
				: null,
			'tugas' => [
				'hari' => $locale($start)?->translatedFormat('l'),
				'tanggal' => $start?->format('Y-m-d'),
				'bidang_pekerjaan' => $position,
				'jabatan' => $position,
				'grade' => $level,
				'jabatan_grade' => $position ? trim($position . ($level ? " / $level" : '')) : $level,
				'melapor_kepada' => $superior ? ['nik' => $superior->nik, 'nama' => $superior->nama, 'jabatan' => OfferingRoles::positionNameOfNik($superior->nik)] : null,
			],
		];
	}
}
