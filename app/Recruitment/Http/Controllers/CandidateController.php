<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Support\StepChecklist;
use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateStage;
use App\Recruitment\Enums\CandidateStatus;
use App\Recruitment\Enums\InterviewStatus;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\ScreeningReviewStatus;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Http\Requests\CandidateRequest;
use App\Recruitment\Http\Requests\ReleaseCandidateRequest;
use App\Recruitment\Http\Requests\WithdrawCandidateRequest;
use App\Recruitment\Models\MstAlasanModel;
use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnCandidateAccountModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCandidateScreeningReviewModel;
use App\Recruitment\Models\TrnCandidateStepModel;
use App\Recruitment\Models\TrnJobVacancyModel;
use App\Recruitment\Support\CandidateAccounts;
use App\Recruitment\Support\CandidateElsewhere;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\CandidatePick;
use App\Recruitment\Support\CandidatePool;
use App\Recruitment\Support\McuLetter;
use App\Recruitment\Support\RecruiterScope;
use App\Recruitment\Support\ScreeningReview;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Candidates HR picked (trn_candidate). Picking is final, so there is no delete endpoint.
 * status is the interview stage; status_rekrutmen is the summary over the candidate's step list.
 */
class CandidateController extends BaseController
{
	/**
	 * GET /candidates?status=&status_rekrutmen=&kode_talent_request=&job_id=&tahap=&screening_rejected=&search=&per_page=
	 * Each row also has `tahap` (the tab of the recruitment screen), `steps` (the candidate's steps with their progress) and
	 * `lowongan` (job id, position, department, location and recruiter of the PTK). `tahap_count` counts every tab over the
	 * other filters, not narrowed by `tahap`. A candidate whose `tahap` is still empty (before candidates:refresh-stage) is
	 * in no count.
	 * `screening_rejected=1` is the Rejected tab of screening: candidates in process whose latest screening review a PTK user
	 * rejected (`screening_rejection` on those rows); `=0` leaves them out (the Screening tab). `screening_rejected_count` counts
	 * them over the other filters, and is also in `tahap_count.screening`.
	 * `failed_at={tahapan}` keeps the candidates who failed that step. Failed candidates have `failure` (the step they failed:
	 * tahapan, kode_alasan, alasan, catatan, diputuskan_by, diputuskan_by_nama, diputuskan_at); other rows have null. With
	 * `status_rekrutmen=failed`, `failed_count` counts the failed candidates per failed step over the other filters, not
	 * narrowed by `failed_at`.
	 */
	public function index(Request $request, RecruiterScope $scope)
	{
		$tahap = $request->query('tahap');
		if ($tahap !== null && $tahap !== '' && CandidateStage::tryFrom($tahap) === null) {
			return $this->jsonFalse('tahap must be one of: ' . implode(', ', array_column(CandidateStage::cases(), 'value')) . '.');
		}
		$failedAt = $request->query('failed_at');
		if ($failedAt !== null && $failedAt !== '' && RecruitmentStep::tryFrom($failedAt) === null) {
			return $this->jsonFalse('failed_at must be one of: ' . implode(', ', array_column(RecruitmentStep::cases(), 'value')) . '.');
		}

		$filtered = TrnCandidateModel::query()
			// a recruiter sees the candidates of their own PTKs only
			->when(!$scope->seesAll($request, 'recruitment_process'), fn($q) => $q->where(fn($q) => $q
				->whereIn('kode_talent_request', $scope->ownPtkCodes($request))
				// payroll's C&B people: the candidates at offering of every PTK
				->when($scope->seesOffering($request), fn($q) => $q->orWhere(fn($q) => $q->atOffering()))))
			->when($request->query('status'), fn($q, $status) => $q->where('status', $status))
			->when($request->query('status_rekrutmen'), fn($q, $status) => $q->where('status_rekrutmen', $status))
			->when($request->query('kode_talent_request'), fn($q, $kode) => $q->where('kode_talent_request', $kode))
			->when($request->query('job_id'), fn($q, $jobId) => $q->whereIn('kode_talent_request', TrnJobVacancyModel::where('job_id', $jobId)->select('kode_talent_request')))
			->when($request->query('search'), function ($q, $search) {
				$q->where(fn($q) => $q
					->where('nama_depan', 'like', "%$search%")
					->orWhere('nama_belakang', 'like', "%$search%")
					->orWhere('email', 'like', "%$search%"));
			});

		$counts = (clone $filtered)->whereNotNull('tahap')->selectRaw('tahap, COUNT(*) AS total')->groupBy('tahap')->pluck('total', 'tahap');
		$rejectedCount = (clone $filtered)->screeningRejected()->count();
		$failedCount = $request->query('status_rekrutmen') === RecruitmentStatus::Failed->value
			? TrnCandidateStepModel::whereIn('kode_candidate', (clone $filtered)->select('kode'))
				->where('hasil', StepProgress::Failed->value)
				->selectRaw('tahapan, COUNT(DISTINCT kode_candidate) AS total')->groupBy('tahapan')->pluck('total', 'tahapan')
				->map(fn($total) => (int) $total)->all()
			: null;
		$page = $filtered->when($tahap, fn($q) => $q->where('tahap', $tahap))
			->when($failedAt, fn($q, $step) => $q->whereHas('steps', fn($s) => $s->where('tahapan', $step)->where('hasil', StepProgress::Failed->value)))
			->when($request->query('screening_rejected') !== null && $request->query('screening_rejected') !== '',
				fn($q) => $q->screeningRejected($request->boolean('screening_rejected')))
			->orderByDesc('created_at')->paginate($this->perPage($request));

		$lowongan = TalentRequest::lowongan($page->getCollection()->pluck('kode_talent_request')->all());
		$rejections = $this->screeningRejections($page->getCollection()->pluck('kode')->all());
		$failures = $this->failures($page->getCollection()->filter(fn($c) => $c->status_rekrutmen === RecruitmentStatus::Failed)->pluck('kode')->all());

		return $this->jsonTrue([
			'data' => $page->getCollection()->map(fn($candidate) => [
				...$candidate->toArray(),
				'steps' => $candidate->stepsWithProgress(),
				'lowongan' => $lowongan[$candidate->kode_talent_request] ?? $this->emptyLowongan($candidate),
				'screening_rejection' => $candidate->isInProcess() && $candidate->tahap === CandidateStage::Screening ? ($rejections[$candidate->kode] ?? null) : null,
				'failure' => $failures[$candidate->kode] ?? null,
				// with_waiting=1 (Recruitment Process): per current step who it waits on, for what, and its checklist
				...($request->boolean('with_waiting') ? ['waiting_on' => StepChecklist::forCandidate($candidate)] : []),
			])->values(),
			'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
			'tahap_count' => collect(CandidateStage::cases())->mapWithKeys(fn($stage) => [$stage->value => (int) ($counts[$stage->value] ?? 0)])->all(),
			'screening_rejected_count' => $rejectedCount,
			// an object even when empty
			...($failedCount === null ? [] : ['failed_count' => (object) $failedCount]),
		]);
	}

	/**
	 * The latest screening review of each candidate when a PTK user rejected it: [kode => {alasan, diputuskan_by, diputuskan_by_nama,
	 * diputuskan_at}]. Candidates whose latest review is not rejected are left out.
	 *
	 * @param array<int, string> $kodes
	 * @return array<string, array<string, ?string>>
	 */
	private function screeningRejections(array $kodes): array
	{
		if (!$kodes) return [];
		$latest = TrnCandidateScreeningReviewModel::whereIn('kode_candidate', $kodes)->orderBy('id')->get()->keyBy('kode_candidate')
			->filter(fn($review) => $review->status === ScreeningReviewStatus::Rejected);
		$names = ScreeningReview::names($latest->pluck('diputuskan_by')->all());

		return $latest->map(fn($review) => [
			'alasan' => $review->alasan,
			'diputuskan_by' => $review->diputuskan_by,
			'diputuskan_by_nama' => $names[$review->diputuskan_by] ?? null,
			'diputuskan_at' => $review->diputuskan_at?->format('Y-m-d H:i:s'),
		])->all();
	}

	/**
	 * The step each failed candidate failed (the first one decided, when more than one failed): [kode => {tahapan, kode_alasan,
	 * alasan, catatan, diputuskan_by, diputuskan_by_nama, diputuskan_at}].
	 *
	 * @param array<int, string> $kodes
	 * @return array<string, array<string, ?string>>
	 */
	private function failures(array $kodes): array
	{
		if (!$kodes) return [];
		$rows = TrnCandidateStepModel::whereIn('kode_candidate', $kodes)->where('hasil', StepProgress::Failed->value)
			->orderBy('diputuskan_at')->orderBy('id')->get()->unique('kode_candidate')->keyBy('kode_candidate');
		$reasons = MstAlasanModel::whereIn('kode', $rows->pluck('kode_alasan')->filter()->unique()->all())->pluck('nama', 'kode');
		$names = ScreeningReview::names($rows->pluck('diputuskan_by')->all());

		return $rows->map(fn($row) => [
			'tahapan' => $row->tahapan->value,
			'kode_alasan' => $row->kode_alasan,
			'alasan' => $reasons[$row->kode_alasan] ?? null,
			'catatan' => $row->catatan,
			'diputuskan_by' => $row->diputuskan_by,
			'diputuskan_by_nama' => $names[$row->diputuskan_by] ?? null,
			'diputuskan_at' => $row->diputuskan_at?->format('Y-m-d H:i:s'),
		])->all();
	}

	/** The vacancy side when the candidate has no PTK: the same keys, all empty. */
	private function emptyLowongan(TrnCandidateModel $candidate): array
	{
		return ['kode_talent_request' => $candidate->kode_talent_request, 'job_id' => null, 'posisi' => null, 'department' => null, 'lokasi' => null, 'recruiter' => null];
	}

	/**
	 * GET /candidates/{kode} — with the psychotest details, the step list, the steps' rows and the Portal 2 account, plus
	 * `lowongan` and `steps_progress` (the steps with their progress) as in the list, and `perusahaan` {kode, nama} (the
	 * candidate's company, McuLetter::candidateCompany). `tahap` is a column of the candidate.
	 */
	public function show(TrnCandidateModel $candidate)
	{
		$candidate->load([
			'detail', 'families', 'trainings', 'jobExperiences', 'references', 'steps', 'interviews', 'technicalTests', 'mcus', 'documentAdministrations.items', 'offerings', 'account',
		]);

		return $this->jsonTrue(['data' => [
			...$candidate->toArray(),
			'steps_progress' => $candidate->stepsWithProgress(),
			'lowongan' => TalentRequest::lowongan([$candidate->kode_talent_request])[$candidate->kode_talent_request] ?? $this->emptyLowongan($candidate),
			'perusahaan' => McuLetter::candidateCompany($candidate),
		]]);
	}

	/**
	 * PUT /candidates/{kode}/poh {kode_poh} — the candidate's point of hire, a province (hr_master.mst_provinsi kode, UAT
	 * 2026-11-30; a location before) set by the recruiter (the user's call, 2026-11-02); needed to pass the interview. Only while
	 * the candidate is in process.
	 */
	public function poh(Request $request, TrnCandidateModel $candidate)
	{
		if (!$candidate->isInProcess()) return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} can no longer change.", 409);
		$data = $request->validate([
			'kode_poh' => ['required', 'string', Rule::exists('hr_master_2026.mst_provinsi', 'kode')->where('kode_negara', 'INA')],
		], ['kode_poh.required' => 'Pick the point of hire.', 'kode_poh.exists' => 'The point of hire must be a province in Indonesia.']);

		$candidate->update(['kode_poh' => $data['kode_poh'], 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => ['kode_poh' => $candidate->kode_poh], 'message' => 'The point of hire was saved.']);
	}

	/** GET /candidates/{kode}/cv — the CV copied from the applicant (the same file). */
	public function cv(TrnCandidateModel $candidate)
	{
		return $this->downloadCv($candidate->cv_url);
	}

	/**
	 * POST /candidates {kode_applied_candidate} — HR picks a shortlisted applicant. The applicant's data is copied into a new
	 * candidate (kode CAND...) with status reviewed_by_hr, in process, and the process (steps in stages, forms) is copied from the
	 * recruitment template of the applicant's PTK. 422 when the PTK is missing or has no template. The applicant row is locked so
	 * two HR users cannot pick the same applicant at once. 409 {reason: in_process_elsewhere, candidate} while the same person is in
	 * process or completed for another application (CandidateElsewhere; no_identitas helps recognise an applicant entered by hand).
	 * The candidate's Portal 2 login is issued and emailed right away
	 * (CandidateAccounts), returned once as `account`, null when the candidate has no email.
	 */
	public function store(CandidateRequest $request)
	{
		$nik = $this->nik($request);
		$applicant = TrnAppliedCandidateModel::find($request->validated('kode_applied_candidate'));
		$ptkStatus = $applicant->kode_talent_request ? TalentRequest::find($applicant->kode_talent_request)?->status : null;
		if (in_array($ptkStatus, TalentRequest::FINISHED, true)) return $this->jsonFalse("The applicant's PTK is $ptkStatus: no more candidates can be picked into it.", 409);
		$template = $applicant->kode_talent_request ? TalentRequest::template($applicant->kode_talent_request) : null;
		if (!$template) return $this->jsonFalse("No recruitment template applies to the applicant's PTK (its recruiter has none and there is no active default), so there is no process to pick them into.", 422);

		// one PTK at a time per person: the named lock keeps two recruiters from picking the same person for two PTKs at once
		// (jsonFalse exits, so the lock is released before answering)
		$lock = CandidateElsewhere::lock($applicant, $request->validated('no_identitas'));
		try {
			$elsewhere = CandidateElsewhere::of($applicant, $request->validated('no_identitas'));
			$candidate = $elsewhere ? null : CandidatePick::create($applicant->kode, $template, $nik);
		} finally {
			CandidateElsewhere::release($lock);
		}
		if ($elsewhere) {
			return $this->jsonFalse(['message' => "This person is already {$elsewhere['status_rekrutmen']} as {$elsewhere['kode']} for {$elsewhere['kode_talent_request']}: they can be picked for another PTK only after failing or withdrawing there.",
				'data' => ['reason' => 'in_process_elsewhere', 'candidate' => $elsewhere]], 409);
		}

		[$account, $message] = $this->issueAccount($candidate, $nik, 'Candidate picked successfully.');

		return $this->jsonTrue(['data' => [...$candidate->refresh()->toArray(), 'stages' => $candidate->stages(), 'account' => $account], 'message' => $message]);
	}

	/**
	 * POST /candidates/manual — HRIS Manual Input (UAT 2026-12-01), multipart: the recruiter fills the career site's application
	 * form for the candidate (ManualCandidateRequest: the POST /apply fields and the CV). The applicant row is saved as entered by
	 * HR (created_by, so the source is manual_input) and picked at once into the PTK: the candidate skips Applicants and Prescreen
	 * and starts at screening, and the Portal 2 login is issued and emailed (`account` carries the password for HR to copy).
	 * All or nothing. 409 when the email is blacklisted, already applied to this PTK, or the person is in process elsewhere, or the
	 * PTK is finished; 422 when the PTK has no recruitment template. The portal's POST /apply is not touched.
	 */
	public function manual(\App\Recruitment\Http\Requests\ManualCandidateRequest $request)
	{
		$nik = $this->nik($request);
		$data = $request->safe()->except('cv');
		$email = \App\Recruitment\Models\TrnTalentPoolModel::normaliseEmail($data['email']);
		$kodePtk = $data['kode_talent_request'];

		if (\App\Recruitment\Models\TrnTalentPoolModel::blacklistOf($email)) {
			return $this->jsonFalse(['message' => 'This person is blacklisted and cannot be entered.', 'data' => ['reason' => 'blacklisted']], 409);
		}
		$ptkStatus = TalentRequest::find($kodePtk)?->status;
		if (in_array($ptkStatus, TalentRequest::FINISHED, true)) return $this->jsonFalse("The PTK is $ptkStatus: no more candidates can be entered into it.", 409);
		$template = TalentRequest::template($kodePtk);
		if (!$template) return $this->jsonFalse('No recruitment template applies to this PTK (its recruiter has none and there is no active default).', 422);
		if (TrnAppliedCandidateModel::whereRaw('LOWER(email) = ?', [$email])->where('kode_talent_request', $kodePtk)->exists()) {
			return $this->jsonFalse(['message' => 'This email has already applied for this PTK. Pick the applicant in Candidate Database instead.', 'data' => ['reason' => 'already_applied']], 409);
		}

		// one PTK at a time per person, as in store(): the named lock is on the email (or the KTP number on record for it)
		$probe = new TrnAppliedCandidateModel(['email' => $data['email']]);
		$lock = CandidateElsewhere::lock($probe, null);
		$cvPath = null;
		$candidate = null;
		try {
			$elsewhere = CandidateElsewhere::of($probe, null);
			if (!$elsewhere) {
				$candidate = DB::transaction(function () use ($data, $request, $template, $nik, &$cvPath) {
					$applied = TrnAppliedCandidateModel::createWithKode([
						...$data,
						'status' => \App\Recruitment\Enums\AppliedCandidateStatus::Shortlisted,
						'aktif' => true,
						'created_by' => $nik,
						'updated_by' => $nik,
					]);
					$cvPath = \App\Recruitment\Support\CandidateFiles::store($request->file('cv'), \App\Recruitment\Support\CandidateFiles::CV, $applied->kode);
					if (!$cvPath) throw new \RuntimeException('The CV could not be saved.');
					$applied->update(['cv_url' => $cvPath]);

					return CandidatePick::create($applied->kode, $template, $nik);
				});
			}
		} catch (\Throwable $e) {
			if ($cvPath) \App\Recruitment\Support\CandidateFiles::delete($cvPath, 'cv');
			throw $e;
		} finally {
			CandidateElsewhere::release($lock);
		}
		if ($elsewhere) {
			return $this->jsonFalse(['message' => "This person is already {$elsewhere['status_rekrutmen']} as {$elsewhere['kode']} for {$elsewhere['kode_talent_request']}: they can be entered for another PTK only after failing or withdrawing there.",
				'data' => ['reason' => 'in_process_elsewhere', 'candidate' => $elsewhere]], 409);
		}

		[$account, $message] = $this->issueAccount($candidate, $nik, 'Candidate entered and moved to screening.');

		return $this->jsonTrue(['data' => [...$candidate->refresh()->toArray(), 'stages' => $candidate->stages(), 'account' => $account], 'message' => $message]);
	}

	/**
	 * Issues and emails the Portal 2 login of a new candidate; without an email the candidate is still saved (HR adds it, then
	 * Generate). Returns [account (with the password for HR) or null, the message].
	 *
	 * @return array{0: ?array, 1: string}
	 */
	private function issueAccount(TrnCandidateModel $candidate, ?string $nik, string $message): array
	{
		if (TrnCandidateAccountModel::normalizeEmail($candidate->email) === '') {
			return [null, $message . ' The candidate has no email, so no portal account was created.'];
		}
		$issued = CandidateAccounts::issue($candidate, $nik);

		return [[
			'email' => $issued['account']->email,
			'password' => $issued['password'],
			'expired_at' => $issued['account']->expired_at->format('Y-m-d H:i:s'),
			'email_status' => $issued['email_status'],
		], $message . match ($issued['email_status']) {
			'sent' => ' The portal account was emailed to the candidate.',
			'queued' => ' The portal account was created and is being emailed to the candidate.',
			default => ' The portal account was created, but the email could not be sent. Please give the candidate the password yourself.',
		}];
	}

	/**
	 * PUT/PATCH /candidates/{kode} — status can only move forward (see CandidateStatus::canMoveTo).
	 * Confirming by hand (confirmed_by_user) passes the interview, so it needs the candidate in process.
	 */
	/** Profile form fields PUT /candidates/{kode} saves on the candidate's application row (trn_applied_candidate). */
	private const APPLICATION_FIELDS = ['tanggal_lahir', 'pendidikan_terakhir', 'posisi_pengalaman', 'kode_posisi_terakhir', 'perusahaan_terakhir', 'kode_sumber_kandidat'];

	public function update(CandidateRequest $request, TrnCandidateModel $candidate)
	{
		$data = $request->validated();
		$confirming = false;

		// the profile form is edited here by the recruiter (it has no review), only while the candidate is in process
		$profileFields = array_diff(array_keys($data), ['status', 'active']);
		if ($profileFields && !$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} can no longer have the profile edited.", 409);
		}

		if (isset($data['status'])) {
			$next = CandidateStatus::from($data['status']);
			if ($next !== $candidate->status && !$candidate->status->canMoveTo($next)) {
				return $this->jsonFalse("Candidate status cannot move from {$candidate->status->value} to {$next->value}.", 409);
			}

			$confirming = $next === CandidateStatus::ConfirmedByUser && $next !== $candidate->status;
			if ($confirming && !$candidate->isInProcess()) {
				return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot be confirmed.", 409);
			}
			if ($confirming && \App\Recruitment\Support\CandidateCosts::missing($candidate, \App\Recruitment\Enums\RecruitmentStep::Interview)) {
				return response()->json(['success' => false, 'message' => 'Fill the required recruitment costs of the interview first.', 'data' => ['missing' => ['recruitment_cost']]], 422);
			}
		}

		// birth date, education and the typed position live on the application row only (the source on both)
		$applicationFields = array_intersect_key($data, array_flip(self::APPLICATION_FIELDS));
		$data = array_diff_key($data, array_flip(array_diff(self::APPLICATION_FIELDS, ['kode_sumber_kandidat'])));
		// the last position's master code is the application's kode_posisi (null = typed under Others)
		if (array_key_exists('kode_posisi_terakhir', $applicationFields)) {
			$applicationFields['kode_posisi'] = $applicationFields['kode_posisi_terakhir'];
			unset($applicationFields['kode_posisi_terakhir']);
		}
		$application = $candidate->appliedCandidate;
		if (array_diff(array_keys($applicationFields), ['kode_sumber_kandidat']) && !$application) {
			return $this->jsonFalse('This candidate has no application (profile form): the birth date, education and position cannot be saved.', 422);
		}

		$nik = $this->nik($request);
		$previous = $candidate->status;
		DB::transaction(function () use ($candidate, $data, $confirming, $nik, $previous, $application, $applicationFields) {
			$candidate->update([...$data, 'updated_by' => $nik]);
			if ($application && $applicationFields) $application->update([...$applicationFields, 'updated_by' => $nik]);
			if (isset($data['status']) && $candidate->status === CandidateStatus::WaitingUserReview && $previous !== $candidate->status) {
				CandidateHistory::log($candidate, CandidateAction::CvSentToUser, null, ['from' => $previous, 'to' => $candidate->status]);
			}
			if ($confirming) $candidate->confirmByUser($nik, $previous);
		});

		return $this->jsonTrue(['data' => $candidate->refresh(), 'message' => 'Candidate updated successfully.']);
	}

	/**
	 * POST /candidates/{kode}/withdraw {kode_alasan, catatan?} — the candidate pulls out (the notes go to the history). Only while in process; final.
	 * status stays as it is.
	 */
	public function withdraw(WithdrawCandidateRequest $request, TrnCandidateModel $candidate)
	{
		if (!$candidate->isInProcess()) {
			return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot withdraw.", 409);
		}

		// a transaction because saving the status also starts the Portal 2 account's deletion countdown
		DB::transaction(function () use ($candidate, $request) {
			$candidate->update([
				'status_rekrutmen' => RecruitmentStatus::Withdrawn,
				'kode_alasan_withdraw' => $request->validated('kode_alasan'),
				'updated_by' => $this->nik($request),
			]);
			CandidateHistory::log($candidate, CandidateAction::Withdrawn, null, [
				'from' => RecruitmentStatus::InProcess, 'to' => RecruitmentStatus::Withdrawn, 'reason' => $request->validated('kode_alasan'),
				'note' => $request->validated('catatan'),
			]);
		});

		return $this->jsonTrue(['data' => $candidate->refresh(), 'message' => 'Candidate withdrawn successfully.']);
	}

	/** Why the candidate cannot be released, or null when they can (see release()). */
	private function cannotRelease(TrnCandidateModel $candidate): ?string
	{
		if ($candidate->status === CandidateStatus::Released) return 'This candidate has already been released.';

		if ($candidate->status_rekrutmen === RecruitmentStatus::InProcess) {
			$failedInterview = $candidate->confirmed_at === null
				&& $candidate->interviews()->where('status', InterviewStatus::Done->value)->exists();

			return $failedInterview ? null : 'A candidate in process can only be released after failing the joint interview.';
		}

		return $candidate->status_rekrutmen === RecruitmentStatus::Completed ? 'A completed candidate cannot be released.' : null;
	}

	/**
	 * POST /candidates/{kode}/release {kode_alasan, blacklist, nama_jabatan_ptk, nama_organisasi_ptk}
	 * Puts the candidate in the talent pool. Allowed for a candidate in process who failed the joint interview
	 * (a done interview, not confirmed), a failed candidate, or a withdrawn one. In one transaction:
	 * 1. the candidate becomes released, and failed if they were in process (withdrawn stays withdrawn),
	 * 2. a talent pool row is created (blacklisted already if the email was blacklisted before),
	 * 3. if HR chose blacklist, every pool row with the candidate's email is blacklisted.
	 */
	public function release(ReleaseCandidateRequest $request, TrnCandidateModel $candidate)
	{
		if ($reason = $this->cannotRelease($candidate)) return $this->jsonFalse($reason, 409);

		$nik = $this->nik($request);
		$data = $request->validated();

		$talentPool = DB::transaction(fn() => CandidatePool::release(
			$candidate, $data['kode_alasan'], $data['catatan'] ?? null, (bool) $data['blacklist'], $nik, $data['nama_jabatan_ptk'], $data['nama_organisasi_ptk'],
		));

		return $this->jsonTrue([
			'data' => ['candidate' => $candidate->refresh(), 'talent_pool' => $talentPool->refresh()],
			'message' => $data['blacklist'] ? 'Candidate released and blacklisted.' : 'Candidate released to the talent pool.',
		]);
	}
}
