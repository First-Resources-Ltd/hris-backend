<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Support\EmployeePosition;
use App\Recruitment\Support\PtkSla;
use App\Recruitment\Http\Requests\TalentRequestCancelRequest;
use App\Recruitment\Http\Requests\TalentRequestFlagsRequest;
use App\Recruitment\Http\Requests\TalentRequestRecruiterRequest;
use App\Recruitment\Http\Requests\TalentRequestStoreRequest;
use App\Recruitment\Http\Requests\TalentRequestTemplateRequest;
use App\Recruitment\Jobs\SendEssPush;
use App\Recruitment\Models\MstAlasanModel;
use App\Recruitment\Models\MstRecruitmentTemplateModel;
use App\Recruitment\Models\TalentRequestRuleModel;
use App\Recruitment\Models\TrnJobVacancyModel;
use App\Recruitment\Models\TrnTalentRequestApproverModel;
use App\Recruitment\Models\TrnTalentRequestBahasaModel;
use App\Recruitment\Models\TrnTalentRequestHistoryModel;
use App\Recruitment\Models\TrnTalentRequestModel;
use App\Recruitment\Support\AfterResponse;
use App\Recruitment\Support\OfferingRoles;
use App\Recruitment\Support\OrgChain;
use App\Recruitment\Support\OrgSlots;
use App\Recruitment\Support\RecruiterScope;
use App\Recruitment\Support\ScreeningReview;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Talent requests / PTK (talent_recruitment.trn_talent_request). HR files the PTK here (the form, prefilled from the position's
 * master text); it is approved and rejected in MSS (api-employee-self-service). This controller also has the recruitment side:
 * the list with status counts, the detail, the companies HR may post under, the recruiter assignment (a row in trn_job_vacancy) and
 * the recruiter's cancel. The vacancy itself is JobVacancyController.
 */
class TalentRequestController extends BaseController
{
	/**
	 * GET /talent-requests?text=&status=&per_page= — PTKs, newest first, with the status the screens use (waiting_approval, waiting_od,
	 * rejected, rejected_od, cancelled, approved, posted, closed) and status_count over the text filter (not the status filter, so the tabs keep their numbers).
	 */
	public function index(Request $request, RecruiterScope $scope)
	{
		$status = $request->query('status');
		if ($status !== null && $status !== '' && !in_array($status, TalentRequest::STATUSES, true)) {
			return $this->jsonFalse('status must be one of: ' . implode(', ', TalentRequest::STATUSES) . '.');
		}

		$query = TalentRequest::query()
			// a recruiter sees the PTKs they are assigned to only
			// (OD, who verifies every approved PTK, sees them all too)
			->when(!$scope->seesAll($request, 'recruitment_employee_request') && !$scope->verifiesOd($request), fn($q) => $q->whereIn('r.kode', $scope->ownPtkCodes($request)))
			->when(trim((string) $request->query('text')) !== '', fn($q) => TalentRequest::search($q, trim((string) $request->query('text'))));
		$statusCount = TalentRequest::statusCount($query);
		// before paginate: it adds the page's limit / offset (and the status filter) to the builder it is given
		$summary = $this->summary(clone $query);

		$page = TalentRequest::select(clone $query)
			->when($status, fn($q) => TalentRequest::whereStatus($q, $status))
			->when($request->query('card'), fn($q, $card) => $this->whereCard($q, (string) $card))
			->orderByDesc('r.created_at')->orderByDesc('r.kode')
			->paginate($this->perPage($request));

		$items = collect($page->items());
		$approvers = TalentRequest::approversOf($items->pluck('kode')->all());
		$counts = TalentRequest::counts($items->pluck('kode')->all());
		$sla = PtkSla::of($items);
		$positions = EmployeePosition::ofMany($items->pluck('created_by')->all());
		// with_template=1 (Recruitment Process): the steps of the template each PTK's candidates get
		$templates = $request->boolean('with_template') ? TalentRequest::templatesOf($items->pluck('kode')->all()) : null;

		return $this->jsonTrue([
			'data' => $page->getCollection()->map(fn($talentRequest) => [
				...TalentRequest::row($talentRequest, $approvers->get($talentRequest->kode)),
				'requester_jabatan' => $positions[$talentRequest->created_by] ?? null,
				'counts' => $counts[$talentRequest->kode],
				'sla' => $sla[$talentRequest->kode] ?? null,
				...($templates === null ? [] : ['recruitment_template' => $templates[$talentRequest->kode]]),
			])->values(),
			'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
			'status_count' => $statusCount,
			'summary' => $summary,
		]);
	}

	/**
	 * card=waiting_approval|waiting_od|no_recruiter|not_posted|needed_soon|closed_this_month: the PTKs one summary card counts (a click on
	 * the card filters the list). An unknown card filters nothing.
	 */
	private function whereCard(\Illuminate\Database\Query\Builder $q, string $card): \Illuminate\Database\Query\Builder
	{
		$today = now(resolve('app_timezone'));

		return match ($card) {
			'waiting_approval' => TalentRequest::whereStatus($q, 'waiting_approval'),
			'waiting_od' => TalentRequest::whereStatus($q, 'waiting_od'),
			'no_recruiter' => TalentRequest::whereStatus($q, 'approved')->whereNull('v.nik_recruiter'),
			// confidential or not advertised PTKs are never posted, so they are not "not posted yet"
			'not_posted' => TalentRequest::whereStatus($q, 'approved')->whereNotNull('v.nik_recruiter')
				->where('r.is_rahasia', false)->where(fn($w) => $w->whereNull('r.is_diiklankan')->orWhere('r.is_diiklankan', true)),
			'needed_soon' => $q->where(fn($w) => TalentRequest::whereStatus($w, 'approved')->orWhere(fn($o) => TalentRequest::whereStatus($o, 'posted')))
				->whereNotNull('r.tanggal_dibutuhkan')->where('r.tanggal_dibutuhkan', '<=', $today->copy()->addDays(14)->toDateString()),
			'closed_this_month' => TalentRequest::whereStatus($q, 'closed')
				->whereBetween('r.closed_at', [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()]),
			default => $q,
		};
	}

	/**
	 * The cards on top of the PTK list (recruitment redesign 2026-11-29), over every PTK the caller may see (not only the page):
	 * waiting approval (and the oldest, in days since filed), waiting for OD (and the oldest, in days since approved), approved
	 * (verified by OD) without a recruiter, approved with a recruiter but not
	 * posted, approved or posted and needed within 14 days (and how many of those have no candidate in process), closed this month.
	 */
	private function summary(\Illuminate\Database\Query\Builder $query): array
	{
		$today = now(resolve('app_timezone'))->startOfDay();
		$rows = TalentRequest::select(clone $query)->get();
		$waiting = $rows->where('status', 'waiting_approval');
		$approved = $rows->where('status', 'approved');
		$soon = $rows->whereIn('status', ['approved', 'posted'])
			->filter(fn($r) => $r->tanggal_dibutuhkan !== null && $r->tanggal_dibutuhkan <= $today->copy()->addDays(14)->toDateString());
		$counts = TalentRequest::counts($soon->pluck('kode')->all());
		$closed = $rows->where('status', 'closed')->filter(fn($r) => $r->closed_at !== null && substr($r->closed_at, 0, 7) === $today->format('Y-m'));
		$oldest = $waiting->pluck('created_at')->filter()->min();
		// waiting for OD since the last approval in MSS
		$waitingOd = $rows->where('status', 'waiting_od');
		$odSince = TalentRequest::approvedAt($waitingOd->pluck('kode')->all());
		$odOldest = collect($odSince)->filter()->min();

		return [
			'waiting_approval' => ['count' => $waiting->count(), 'oldest_days' => $oldest ? (int) abs(\Carbon\Carbon::parse($oldest)->startOfDay()->diffInDays($today)) : null],
			'waiting_od' => ['count' => $waitingOd->count(), 'oldest_days' => $odOldest ? (int) abs(\Carbon\Carbon::parse($odOldest)->startOfDay()->diffInDays($today)) : null],
			'no_recruiter' => $approved->whereNull('nik_recruiter')->count(),
			'not_posted' => $approved->whereNotNull('nik_recruiter')->filter(fn($r) => !$r->is_rahasia && $r->is_diiklankan !== 0 && $r->is_diiklankan !== false)->count(),
			'needed_soon' => ['count' => $soon->count(), 'no_candidate' => $soon->filter(fn($r) => ($counts[$r->kode]['in_process'] ?? 0) === 0)->count()],
			'closed_this_month' => ['count' => $closed->count(), 'seats' => (int) $closed->sum('jumlah_kebutuhan')],
		];
	}

	/**
	 * GET /talent-requests/prefill?id_struktur_organisasi_detail=&nik_digantikan= — the starting text of the PTK form for the position
	 * of a slot, from the master (mst_posisi_detail): deskripsi_pekerjaan, kompetensi_wajib, kompetensi_tambahan, plus the raw
	 * uraian_pekerjaan rows (for a "reset to master"). The requester edits the three texts; the master is never changed.
	 * A replacement has no slot yet: send nik_digantikan instead (the slot is the one that person holds, as when filing).
	 */
	public function prefill(Request $request)
	{
		$slot = $request->query('id_struktur_organisasi_detail');
		$nikDigantikan = trim((string) $request->query('nik_digantikan'));
		if (($slot === null || $slot === '') && $nikDigantikan === '') return $this->jsonFalse('Send id_struktur_organisasi_detail, or nik_digantikan for a replacement.');
		if ($slot !== null && $slot !== '' && !ctype_digit((string) $slot)) return $this->jsonFalse('id_struktur_organisasi_detail must be a number.');

		$slot = ($slot === null || $slot === '') ? null : (int) $slot;
		if ($nikDigantikan !== '') {
			[$slot, $error] = TalentRequest::replacementSlot($nikDigantikan, $slot);
			if ($error) return $this->jsonFalse($error, 422);
		}

		$kodePosisi = TalentRequest::positionOfSlot($slot);
		if ($kodePosisi === null) return $this->jsonFalse('Slot not found, or it has no position.', 404);

		$template = MstRecruitmentTemplateModel::forRecruiter(null);

		return $this->jsonTrue(['data' => [
			'id_struktur_organisasi_detail' => $slot, 'posisi_kode' => $kodePosisi, ...TalentRequest::prefill($kodePosisi),
			// read-only preview: the default process; the PTK gets its recruiter's template (else this one) when the recruiter is assigned
			'recruitment_process' => $template?->process(),
			// the templates HR may choose for the PTK (kode_recruitment_template on POST /talent-requests); is_default marks the preselected one
			'recruitment_templates' => MstRecruitmentTemplateModel::where('aktif', true)->orderByDesc('is_default')->orderBy('nama')->get(['kode', 'nama', 'is_default'])
				->map(fn($t) => ['kode' => $t->kode, 'nama' => $t->nama, 'is_default' => (bool) $t->is_default])->values(),
		]]);
	}

	/**
	 * POST /talent-requests — files a PTK (the form, see TalentRequestStoreRequest). Checks, in this order: the slot (new position:
	 * the one sent; replacement: the one the person leaving holds) exists and is open; a new position needs a free seat (holders <
	 * budget; a replacement targets a held slot, so it skips this); no other PTK of the slot waits for approval (409); the slot has
	 * at least one eligible approver above it by the company rule (TalentRequestRuleModel, 422). Then the PTK, its approvers and its languages in one transaction. The PTK
	 * gets its recruitment template later, when its recruiter is assigned (assignRecruiter).
	 * The texts are stored as sent: the master text is only a prefill. TODO: which HR logins may file (any for now).
	 */
	public function store(TalentRequestStoreRequest $request)
	{
		$data = $request->validated();
		$replacement = $data['alasan_kebutuhan'] === 'penggantian';

		if ($replacement) {
			[$slot, $error] = TalentRequest::replacementSlot($data['nik_digantikan'], isset($data['id_struktur_organisasi_detail']) ? (int) $data['id_struktur_organisasi_detail'] : null);
			if ($error) return $this->jsonFalse($error, 422);
		} else {
			$slot = (int) $data['id_struktur_organisasi_detail'];
		}

		$info = OrgSlots::find([$slot])->get($slot);
		$today = now(resolve('app_timezone'))->toDateString();
		if (!$info || ($info->end_date !== null && $info->end_date < $today)) return $this->jsonFalse('The slot does not exist or has ended.', 422);

		if (!$replacement) {
			$held = count(OrgChain::holdersOf([$slot]));
			if ($held >= (int) $info->budget) return $this->jsonFalse("The slot has no free seat ($held of {$info->budget} taken).", 422);
		}

		$waiting = TalentRequest::pendingOnSlot($slot);
		if ($waiting) return $this->jsonFalse("$waiting is already waiting for approval for this slot.", 409);

		// the company rule: how many approvers, how many grade-group letters above the slot's parent (ESS applies the same rule)
		[$approverCount, $levelsAbove] = TalentRequestRuleModel::forCompany(TalentRequest::ruleCompanyFor($slot));
		$approvers = TalentRequest::approversFor($slot, $approverCount, $levelsAbove);
		if (!$approvers) {
			return $this->jsonFalse("No one above the slot is senior enough to approve a PTK ($levelsAbove or more grade-group letters above its parent).", 422);
		}

		$nik = $this->nik($request);
		$fields = Arr::except($data, ['bahasa', 'id_struktur_organisasi_detail']);
		if (!$replacement) $fields = array_merge($fields, ['nik_digantikan' => null, 'keterangan_penggantian' => null, 'tanggal_terakhir_bekerja' => null]);
		// a replacement joins the company of the person replaced; a new seat is left empty (chosen at the offering)
		$fields['kode_perusahaan'] = $replacement ? TalentRequest::companyOf($fields['nik_digantikan'], $fields['tanggal_terakhir_bekerja'] ?? null) : null;

		$kode = DB::transaction(function () use ($fields, $slot, $approvers, $data, $nik) {
			$ptk = TrnTalentRequestModel::createWithKode([
				...$fields,
				'id_struktur_organisasi_detail' => $slot,
				// kept with the PTK so a later change of the rule does not touch it (ESS requiredApprovals())
				'jumlah_approver' => count($approvers),
				'jumlah_kebutuhan' => TalentRequest::HEADCOUNT,
				'aktif' => true,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			foreach ($approvers as $approver) {
				TrnTalentRequestApproverModel::create([...$approver, 'kode_talent_request' => $ptk->kode, 'created_by' => $nik, 'updated_by' => $nik]);
			}
			foreach ($data['bahasa'] ?? [] as $language) {
				TrnTalentRequestBahasaModel::create([...$language, 'kode_talent_request' => $ptk->kode, 'created_by' => $nik, 'updated_by' => $nik]);
			}

			return $ptk->kode;
		});

		return $this->jsonTrue(['data' => TalentRequest::detail(TalentRequest::find($kode), TalentRequest::approversOf([$kode])->get($kode)), 'message' => 'PTK created successfully.']);
	}

	/**
	 * PATCH /talent-requests/{kode}/flags {is_diiklankan?, is_rahasia?} — corrects the form's two yes/no flags (a misclick). Only the
	 * Talent Management Manager (slot posting_so_detail_id), like posting (403). 409 once the vacancy is posted or the PTK is
	 * cancelled: a posted vacancy is on the web portal, so hiding it is the vacancy edit's business. Every field that really changes
	 * gets a row in trn_talent_request_history and the PTK's updated_by; sending the current values changes nothing.
	 */
	public function flags(TalentRequestFlagsRequest $request, string $kode)
	{
		$nik = $this->nik($request);
		if (!OfferingRoles::isTalentManagementManager($nik)) return $this->jsonFalse('Only the Talent Management Manager can change the flags of a PTK.', 403);

		$talentRequest = TalentRequest::find($kode);
		if (!$talentRequest) return $this->jsonFalse('PTK not found.', 404);
		if (in_array($talentRequest->status, ['posted', ...TalentRequest::FINISHED], true)) {
			return $this->jsonFalse("The PTK is {$talentRequest->status}: its flags can no longer be changed.", 409);
		}

		$failed = DB::transaction(function () use ($kode, $request, $nik) {
			$ptk = TrnTalentRequestModel::lockForUpdate()->find($kode);
			// the status was read before the lock: a post or a cancel may have come in between
			$status = TalentRequest::find($kode)->status;
			if (in_array($status, ['posted', ...TalentRequest::FINISHED], true)) return "The PTK is $status: its flags can no longer be changed.";

			$now = now(resolve('app_timezone'));
			$changes = [];
			foreach ($request->safe()->only(['is_diiklankan', 'is_rahasia']) as $column => $value) {
				if ((bool) $ptk->$column === (bool) $value) continue;

				TrnTalentRequestHistoryModel::create(['kode_talent_request' => $kode, 'kolom' => $column, 'dari' => (int) $ptk->$column, 'ke' => (int) $value, 'nik' => $nik, 'created_at' => $now]);
				$changes[$column] = (bool) $value;
			}
			if ($changes) $ptk->update([...$changes, 'updated_by' => $nik]);

			return null;
		});
		if ($failed) return $this->jsonFalse($failed, 409);

		return $this->jsonTrue(['data' => TalentRequest::detail(TalentRequest::find($kode), TalentRequest::approversOf([$kode])->get($kode)), 'message' => 'PTK flags updated successfully.']);
	}

	/**
	 * POST /talent-requests/{kode}/cancel {kode_alasan, catatan?} — the recruiter cancels the PTK, approved or not. With a recruiter
	 * assigned only they may (403); before one is assigned, any HR login (like the assignment itself). 409 when it already is rejected,
	 * cancelled or closed, or while a candidate of it is still in process ({reason: candidates_in_process, candidates: [{kode, nama}]}).
	 * ESS reads canceled_at, so approving it in MSS stops and its vacancy leaves the web portal. The requester and approvers get an MSS push.
	 */
	public function cancel(TalentRequestCancelRequest $request, string $kode)
	{
		$talentRequest = TalentRequest::find($kode);
		if (!$talentRequest) return $this->jsonFalse('PTK not found.', 404);

		$nik = $this->nik($request);
		if ($talentRequest->nik_recruiter !== null && $talentRequest->nik_recruiter !== $nik) {
			return $this->jsonFalse('Only the recruiter of this PTK can cancel it.', 403);
		}

		$failed = DB::transaction(function () use ($kode, $request, $nik) {
			$ptk = TrnTalentRequestModel::lockForUpdate()->find($kode);
			// read under the lock: an approver's rejection or a posted onboarding may have come in between
			$status = TalentRequest::find($kode)->status;
			if (in_array($status, TalentRequest::FINISHED, true)) return ["The PTK is $status: it can no longer be cancelled.", []];

			$candidates = TalentRequest::candidatesInProcess($kode);
			if ($candidates->isNotEmpty()) {
				$names = $candidates->map(fn($c) => $c->fullName())->implode(', ');

				return ["Finish the candidates still in process first: $names.", [
					'reason' => 'candidates_in_process',
					'candidates' => $candidates->map(fn($c) => ['kode' => $c->kode, 'nama' => $c->fullName()])->values()->all(),
				]];
			}

			$now = now(resolve('app_timezone'));
			$ptk->update([
				'canceled_by' => $nik, 'canceled_at' => $now, 'updated_by' => $nik,
				'kode_alasan_cancel' => $request->validated('kode_alasan'), 'catatan_cancel' => $request->validated('catatan'),
			]);
			TrnTalentRequestHistoryModel::create(['kode_talent_request' => $kode, 'kolom' => 'status', 'dari' => $status, 'ke' => 'cancelled', 'nik' => $nik, 'created_at' => $now]);
			$this->pushCancelled($kode, $nik, $request->validated('kode_alasan'));

			return null;
		});
		if ($failed) return $this->jsonFalse(['message' => $failed[0], 'data' => $failed[1]], 409);

		return $this->jsonTrue(['data' => TalentRequest::detail(TalentRequest::find($kode), TalentRequest::approversOf([$kode])->get($kode)), 'message' => 'PTK cancelled successfully.']);
	}

	/**
	 * POST /talent-requests/{kode}/od-verify {catatan?} — OD verifies a PTK every approver in MSS approved (status waiting_od); a
	 * recruiter can be assigned from then on. Route key hris_web.recruitment.recruitment_employee_request.od_verify. 409 when the
	 * PTK is not waiting for OD. The requester and approvers get an MSS push.
	 */
	public function odVerify(Request $request, string $kode)
	{
		$data = $request->validate(['catatan' => ['nullable', 'string', 'max:1000']]);

		return $this->decideOd($request, $kode, TalentRequest::OD_VERIFIED, $data['catatan'] ?? null);
	}

	/**
	 * POST /talent-requests/{kode}/od-reject {catatan} — OD rejects a PTK waiting for it, with a reason (5-1000 characters). The PTK
	 * ends (status rejected_od): canceled_at / canceled_by are set like an approver's rejection, so ESS shows it cancelled, its slot
	 * is free again and MSS shows OD's reason (od). Same key and 409 as od-verify. The requester and approvers get an MSS push.
	 */
	public function odReject(Request $request, string $kode)
	{
		$data = $request->validate(['catatan' => ['required', 'string', 'min:5', 'max:1000']]);

		return $this->decideOd($request, $kode, TalentRequest::OD_REJECTED, trim($data['catatan']));
	}

	private function decideOd(Request $request, string $kode, string $decision, ?string $catatan)
	{
		if (!TalentRequest::find($kode)) return $this->jsonFalse('PTK not found.', 404);
		$nik = $this->nik($request);

		$failed = DB::transaction(function () use ($kode, $decision, $catatan, $nik) {
			$ptk = TrnTalentRequestModel::lockForUpdate()->find($kode);
			// read under the lock: another OD decision, an approver's rejection or a cancel may have come in between
			$status = TalentRequest::find($kode)->status;
			if ($status !== 'waiting_od') {
				return $status === 'waiting_approval'
					? 'The PTK still waits for its approvers in MSS: OD verifies it once it is approved.'
					: "The PTK is $status: it is not waiting for OD.";
			}

			$now = now(resolve('app_timezone'));
			$rejected = $decision === TalentRequest::OD_REJECTED;
			$ptk->update([
				'od_status' => $decision, 'od_at' => $now, 'od_by' => $nik, 'od_catatan' => $catatan, 'updated_by' => $nik,
				...($rejected ? ['canceled_at' => $now, 'canceled_by' => $nik] : []),
			]);
			TrnTalentRequestHistoryModel::create(['kode_talent_request' => $kode, 'kolom' => 'status', 'dari' => $status,
				'ke' => $rejected ? 'rejected_od' : 'approved', 'nik' => $nik, 'created_at' => $now]);
			$this->pushOd($kode, $nik, $rejected, $catatan);

			return null;
		});
		if ($failed) return $this->jsonFalse(['message' => $failed, 'data' => ['reason' => 'not_waiting_od']], 409);

		return $this->jsonTrue([
			'data' => TalentRequest::detail(TalentRequest::find($kode), TalentRequest::approversOf([$kode])->get($kode)),
			'message' => $decision === TalentRequest::OD_REJECTED ? 'PTK rejected by OD.' : 'PTK verified by OD.',
		]);
	}

	/** Tells the PTK's requester and approvers in MSS about OD's decision once the transaction commits. Tapping it opens the PTK. */
	private function pushOd(string $kode, string $nik, bool $rejected, ?string $catatan): void
	{
		$niks = array_values(array_diff(array_map('strval', array_keys(TalentRequest::screeningUsers($kode))), [$nik]));
		if (!$niks) return;

		$name = ScreeningReview::names([$nik])[$nik] ?? 'OD';
		[$title, $text] = $rejected
			? ['PTK Rejected by OD', "$kode was rejected by $name (OD). Reason: $catatan"]
			: ['PTK Verified by OD', "$kode was verified by $name (OD). A recruiter will be assigned next."];
		DB::afterCommit(function () use ($niks, $kode, $title, $text, $nik) {
			SendEssPush::dispatch($niks, $title, $text, ['type' => 'ptk', 'id' => $kode], $nik);
			AfterResponse::workQueue();
		});
	}

	/** Tells the PTK's requester and approvers in MSS (not the recruiter who cancelled) once the transaction commits. Tapping it opens the PTK. */
	private function pushCancelled(string $kode, string $nik, string $kodeAlasan): void
	{
		$niks = array_values(array_diff(array_map('strval', array_keys(TalentRequest::screeningUsers($kode))), [$nik]));
		if (!$niks) return;

		$name = ScreeningReview::names([$nik])[$nik] ?? 'the recruiter';
		$reason = MstAlasanModel::whereKey($kodeAlasan)->value('nama');
		DB::afterCommit(function () use ($niks, $kode, $name, $reason, $nik) {
			SendEssPush::dispatch($niks, 'PTK Canceled', "$kode was cancelled by $name. Reason: $reason.", ['type' => 'ptk', 'id' => $kode], $nik);
			AfterResponse::workQueue();
		});
	}

	/** GET /talent-requests/{kode} */
	public function show(string $kode)
	{
		$talentRequest = TalentRequest::find($kode);
		if (!$talentRequest) return $this->jsonFalse('PTK not found.', 404);

		return $this->jsonTrue(['data' => [
			...TalentRequest::detail($talentRequest, TalentRequest::approversOf([$kode])->get($kode)),
			'requester_jabatan' => EmployeePosition::of($talentRequest->created_by),
			'counts' => TalentRequest::counts([$kode])[$kode],
			'sla' => PtkSla::of([$talentRequest])[$kode] ?? null,
		]]);
	}

	/** GET /talent-requests/{kode}/history — the changes made to the PTK after it was filed (flags, status), newest first. */
	public function history(string $kode)
	{
		if (!TalentRequest::find($kode)) return $this->jsonFalse('PTK not found.', 404);

		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');
		$rows = DB::table((new TrnTalentRequestHistoryModel)->getTable() . ' as h')
			->leftJoin($hrMaster . 'mst_biodata as b', 'b.nik', '=', 'h.nik')
			->where('h.kode_talent_request', $kode)
			->orderByDesc('h.created_at')->orderByDesc('h.id')
			->get(['h.id', 'h.kolom', 'h.dari', 'h.ke', 'h.nik', 'b.nama', 'h.created_at']);

		return $this->jsonTrue(['data' => $rows->map(fn($r) => [
			'id' => $r->id, 'kolom' => $r->kolom, 'dari' => $r->dari, 'ke' => $r->ke,
			'oleh' => $r->nik === null ? null : ['nik' => $r->nik, 'nama' => $r->nama],
			'created_at' => $r->created_at,
		])->values()]);
	}

	/** GET /talent-requests/{kode}/companies— the companies HR may pick when posting: those mapped to the PTK's location. */
	public function companies(string $kode)
	{
		$talentRequest = TalentRequest::find($kode);
		if (!$talentRequest) return $this->jsonFalse('PTK not found.', 404);

		return $this->jsonTrue(['data' => TalentRequest::companies($talentRequest->lokasi_kode)]);
	}

	/**
	 * GET /talent-requests/recruiters?search=&limit= — who can be assigned as a PTK's recruiter: the current holders of the recruitment
	 * tree of the organisation structure (config recruitment.recruiter_root_so_detail_id and the slots below it), by name. limit defaults to 50, at most 200.
	 */
	public function recruiters(Request $request)
	{
		$limit = min(max((int) $request->query('limit', 50), 1), 200);

		return $this->jsonTrue(['data' => OfferingRoles::recruiters((string) $request->query('search'), $limit)]);
	}

	/**
	 * PUT /talent-requests/{kode}/recruiter {nik_recruiter} — assigns (or changes) the recruiter of an approved (verified by OD) or
	 * posted PTK; 409 {reason: waiting_od} while OD has not verified it. This
	 * creates the vacancy row, not yet posted, and sets the PTK's recruitment template: the recruiter's own, else the default (422
	 * when neither exists). Once a candidate of the PTK was picked the template stays (their process is already copied).
	 * TODO: only the Manager Recruitment may do this; for now any HR login.
	 */
	public function assignRecruiter(TalentRequestRecruiterRequest $request, string $kode)
	{
		$talentRequest = TalentRequest::find($kode);
		if (!$talentRequest) return $this->jsonFalse('PTK not found.', 404);
		if ($talentRequest->status === 'waiting_od') {
			return $this->jsonFalse(['message' => 'OD has not verified this PTK yet: a recruiter can be assigned once OD verifies it.', 'data' => ['reason' => 'waiting_od']], 409);
		}
		if (!in_array($talentRequest->status, ['approved', 'posted'], true)) {
			return $this->jsonFalse("The PTK is {$talentRequest->status}: a recruiter can only be assigned to an approved PTK.", 409);
		}

		// candidates get the recruiter's recruitment template (else the default) when picked: one must exist
		$chosen = DB::table(TalentRequest::table())->where('kode', $kode)->value('kode_recruitment_template');
		if (!MstRecruitmentTemplateModel::forTalentRequest($chosen, $request->validated('nik_recruiter'))) {
			return $this->jsonFalse('This recruiter has no recruitment template and there is no active default template. Set one up in Configuration first.', 422);
		}

		$nik = $this->nik($request);
		$now = now(resolve('app_timezone'));
		DB::transaction(function () use ($kode, $request, $nik, $now) {
			$vacancy = TrnJobVacancyModel::where('kode_talent_request', $kode)->lockForUpdate()->first();
			if ($vacancy) {
				$vacancy->update(['nik_recruiter' => $request->validated('nik_recruiter'), 'assigned_at' => $now, 'assigned_by' => $nik, 'updated_by' => $nik]);
			} else {
				TrnJobVacancyModel::create(['kode_talent_request' => $kode, 'nik_recruiter' => $request->validated('nik_recruiter'), 'assigned_at' => $now, 'assigned_by' => $nik, 'created_by' => $nik, 'updated_by' => $nik]);
			}
		});

		return $this->jsonTrue(['data' => TalentRequest::detail(TalentRequest::find($kode), TalentRequest::approversOf([$kode])->get($kode)), 'message' => 'Recruiter assigned successfully.']);
	}

	/**
	 * PUT /talent-requests/{kode}/template {kode_recruitment_template} — HR's choice of the recruitment template of the PTK (an active
	 * template; null removes the choice: the recruiter's template, else the default, applies). Only while the PTK waits for approval
	 * (409 after: candidates may follow it). The process is copied at the candidate pick, so nothing else changes.
	 */
	public function assignTemplate(TalentRequestTemplateRequest $request, string $kode)
	{
		$nik = $this->nik($request);
		$template = $request->validated('kode_recruitment_template');

		$failed = DB::transaction(function () use ($kode, $template, $nik) {
			$ptk = TrnTalentRequestModel::lockForUpdate()->find($kode);
			if (!$ptk) return ['PTK not found.', 404];
			// read after the lock: an approval or a cancel may have come in between
			$status = TalentRequest::find($kode)->status;
			if ($status !== 'waiting_approval') return ["The PTK is $status: its recruitment template can only be changed while it waits for approval.", 409];

			$ptk->update(['kode_recruitment_template' => $template, 'updated_by' => $nik]);

			return null;
		});
		if ($failed) return $this->jsonFalse(...$failed);

		return $this->jsonTrue(['data' => TalentRequest::detail(TalentRequest::find($kode), TalentRequest::approversOf([$kode])->get($kode)), 'message' => 'Recruitment template saved successfully.']);
	}

	/**
	 * GET /talent-requests/dropdown?search=&all=1 — PTKs open for applications (active, not cancelled), newest first. all=1 adds
	 * the inactive and cancelled ones. search matches the PTK number or its position/department/structure.
	 */
	public function dropdown(Request $request, RecruiterScope $scope)
	{
		$rows = DB::table(TalentRequest::table())
			// a recruiter picks only from the PTKs they are assigned to
			->when(!$scope->seesAll($request, 'recruitment_employee_request'), fn($q) => $q->whereIn('kode', $scope->ownPtkCodes($request)))
			->when(!$request->boolean('all'), fn($q) => $q->where('aktif', 1)->whereNull('canceled_at'))
			->when($request->query('search'), function ($q, $search) {
				$slotIds = OrgSlots::search(OrgSlots::query(), $search)->pluck('d.id');

				return $q->where(fn($q) => $q->where('kode', 'like', "%$search%")->orWhereIn('id_struktur_organisasi_detail', $slotIds));
			})
			->orderByDesc('created_at')
			->orderByDesc('kode')
			->get(['kode', 'id_struktur_organisasi_detail', 'tanggal_dibutuhkan', 'kategori_kebutuhan', 'jumlah_kebutuhan', 'aktif', 'canceled_at']);

		$slots = OrgSlots::find($rows->pluck('id_struktur_organisasi_detail')->filter()->all());

		return $this->jsonTrue(['data' => $rows->map(fn($row) => [
			'kode' => $row->kode,
			'id_struktur_organisasi_detail' => $row->id_struktur_organisasi_detail,
			'nama' => $slots[$row->id_struktur_organisasi_detail]->nama ?? null,
			'posisi' => $slots[$row->id_struktur_organisasi_detail]->posisi ?? null,
			'department' => $slots[$row->id_struktur_organisasi_detail]->department ?? null,
			'struktur' => $slots[$row->id_struktur_organisasi_detail]->struktur ?? null,
			'tanggal_dibutuhkan' => $row->tanggal_dibutuhkan,
			'kategori_kebutuhan' => $row->kategori_kebutuhan,
			'jumlah_kebutuhan' => $row->jumlah_kebutuhan,
			'open' => (bool) $row->aktif && $row->canceled_at === null,
		])]);
	}
}
