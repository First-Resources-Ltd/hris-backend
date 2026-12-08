<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Support\PtkSla;
use App\Recruitment\Http\Requests\JobVacancyRequest;
use App\Recruitment\Models\TrnJobVacancyModel;
use App\Recruitment\Support\OfferingRoles;
use App\Recruitment\Support\RecruiterScope;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The job vacancy of a PTK: posted after a recruiter was assigned (TalentRequestController@assignRecruiter), then edited, and
 * listed. One vacancy per PTK. Only the Talent Management Manager (slot posting_so_detail_id, from the org structure) may post or edit.
 */
class JobVacancyController extends BaseController
{
	/**
	 * GET /vacancy?text=&aktif=1|0&per_page= — posted vacancies, newest first. aktif=1: open today (and the PTK is not
	 * cancelled or closed); aktif=0: everything else.
	 */
	public function index(Request $request, RecruiterScope $scope)
	{
		$today = now(resolve('app_timezone'))->toDateString();
		$open = 'r.canceled_at IS NULL AND r.closed_at IS NULL AND v.tanggal_aktif <= ? AND v.tanggal_nonaktif >= ?';

		$scoped = TalentRequest::query()->whereNotNull('v.posted_at')
			// a recruiter sees the vacancies of their own PTKs only
			->when(!$scope->seesAll($request, 'recruitment_job_vacancy'), fn($q) => $q->whereIn('r.kode', $scope->ownPtkCodes($request)));
		$summary = $this->summary(clone $scoped, $today);

		$page = TalentRequest::select(clone $scoped
			->when(trim((string) $request->query('text')) !== '', fn($q) => TalentRequest::search($q, trim((string) $request->query('text'))))
			->when($request->has('aktif') && $request->query('aktif') !== '', fn($q) => $request->boolean('aktif')
				? $q->whereRaw($open, [$today, $today])
				: $q->whereRaw("NOT ($open)", [$today, $today])))
			->orderByDesc('v.posted_at')->orderByDesc('v.id')
			->paginate($this->perPage($request));

		$counts = TalentRequest::counts(collect($page->items())->pluck('kode')->all());
		$sla = PtkSla::of($page->items());
		$uraian = TalentRequest::uraian(collect($page->items())->pluck('posisi_kode')->all());

		return $this->jsonTrue([
			'data' => $page->getCollection()->map(fn($talentRequest) => [...$this->row($talentRequest, $counts[$talentRequest->kode], $uraian[$talentRequest->posisi_kode] ?? []), 'sla' => $sla[$talentRequest->kode] ?? null])->values(),
			'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
			'summary' => $summary,
		]);
	}

	/**
	 * The cards on top of the vacancy list (recruitment redesign 2026-11-29), over every open vacancy the caller may see: how many
	 * are open and the seats still to fill, their applicants and how many nobody has read yet (and since when), closing within
	 * 7 days (and how many of those still have an open seat), and open vacancies nobody has applied to (the oldest one named).
	 */
	private function summary(\Illuminate\Database\Query\Builder $scoped, string $today): array
	{
		$open = TalentRequest::select($scoped->whereRaw('r.canceled_at IS NULL AND r.closed_at IS NULL AND v.tanggal_aktif <= ? AND v.tanggal_nonaktif >= ?', [$today, $today]))->get();
		$counts = TalentRequest::counts($open->pluck('kode')->all());
		$soon = \Carbon\Carbon::parse($today)->addDays(7)->toDateString();
		$closing = $open->filter(fn($v) => $v->tanggal_nonaktif <= $soon);
		$empty = $open->filter(fn($v) => $counts[$v->kode]['applicants'] === 0)->sortBy('posted_at');
		$oldestUnread = $open->isEmpty() ? null : TrnAppliedCandidateModel::whereIn('kode_talent_request', $open->pluck('kode')->all())
			->whereNull('reviewed_at')->min('created_at');
		$seatsOpen = fn($v) => max(0, (int) $v->jumlah_kebutuhan - $counts[$v->kode]['hired']);

		return [
			'open' => ['count' => $open->count(), 'seats' => (int) $open->sum($seatsOpen)],
			'applicants' => (int) $open->sum(fn($v) => $counts[$v->kode]['applicants']),
			'not_reviewed' => [
				'count' => (int) $open->sum(fn($v) => $counts[$v->kode]['not_reviewed']),
				'oldest_days' => $oldestUnread ? (int) abs(\Carbon\Carbon::parse($oldestUnread)->startOfDay()->diffInDays(\Carbon\Carbon::parse($today))) : null,
			],
			'closing_soon' => ['count' => $closing->count(), 'with_open_seats' => $closing->filter(fn($v) => $seatsOpen($v) > 0)->count()],
			'no_applicants' => [
				'count' => $empty->count(),
				'oldest' => $empty->isEmpty() ? null : [
					'posisi' => $empty->first()->posisi_nama,
					'days' => (int) abs(\Carbon\Carbon::parse($empty->first()->posted_at)->startOfDay()->diffInDays(\Carbon\Carbon::parse($today))),
				],
			],
		];
	}

	/**
	 * POST /talent-requests/{kode}/vacancy {deskripsi?} — posts the vacancy of an approved PTK that has a recruiter, with nothing
	 * to pick: the company is the PTK's (empty for a new seat), active from today until today + recruitment.vacancy_days.
	 */
	public function store(JobVacancyRequest $request, string $kode)
	{
		if ($denied = $this->onlyTalentManagementManager($request, 'post a vacancy')) return $denied;

		$talentRequest = TalentRequest::find($kode);
		if (!$talentRequest) return $this->jsonFalse('PTK not found.', 404);
		if ($talentRequest->status === 'posted') return $this->jsonFalse('This PTK is already posted.', 409);
		if ($talentRequest->status !== 'approved') return $this->jsonFalse("The PTK is {$talentRequest->status}: only an approved PTK can be posted.", 409);
		// the PTK form says whether the position may be advertised: a confidential one never goes to the web portal
		if ($talentRequest->is_rahasia) return $this->jsonFalse('This PTK is marked confidential: it is never posted to the web portal.', 409);
		if (!$talentRequest->is_diiklankan) return $this->jsonFalse('This PTK is marked not to be advertised openly: it is not posted to the web portal.', 409);
		if ($talentRequest->nik_recruiter === null) {
			return response()->json(['success' => false, 'message' => 'Assign a recruiter before posting.', 'data' => ['missing' => ['recruiter']]], 422);
		}

		$nik = $this->nik($request);
		$today = now(resolve('app_timezone'));
		$failed = DB::transaction(function () use ($kode, $request, $nik, $today, $talentRequest) {
			$vacancy = TrnJobVacancyModel::where('kode_talent_request', $kode)->lockForUpdate()->first();
			if ($vacancy->posted_at !== null) return 'This PTK is already posted.';

			$vacancy->update([
				'job_id' => TrnJobVacancyModel::nextJobId(),
				// the PTK's company (empty for a new seat: chosen at the offering)
				'kode_perusahaan' => $talentRequest->kode_perusahaan,
				// without a description of its own, the vacancy starts from the position's description in the master
				'deskripsi' => trim((string) $request->validated('deskripsi')) !== '' ? $request->validated('deskripsi') : TalentRequest::deskripsiForVacancy($talentRequest->posisi_kode, $talentRequest->deskripsi_pekerjaan),
				'tanggal_aktif' => $today->toDateString(),
				'tanggal_nonaktif' => $today->copy()->addDays((int) config('recruitment.vacancy_days', 30))->toDateString(),
				'posted_at' => $today,
				'updated_by' => $nik,
			]);

			return null;
		});
		if ($failed) return $this->jsonFalse($failed, 409);

		return $this->jsonTrue(['data' => TalentRequest::detail(TalentRequest::find($kode), TalentRequest::approversOf([$kode])->get($kode)), 'message' => 'Job vacancy posted successfully.']);
	}

	/** PUT|PATCH /talent-requests/{kode}/vacancy {tanggal_nonaktif?, deskripsi?} — edits a posted vacancy of a PTK that is not cancelled. */
	public function update(JobVacancyRequest $request, string $kode)
	{
		if ($denied = $this->onlyTalentManagementManager($request, 'edit a posted vacancy')) return $denied;

		$talentRequest = TalentRequest::find($kode);
		if (!$talentRequest) return $this->jsonFalse('PTK not found.', 404);
		if ($talentRequest->status !== 'posted') return $this->jsonFalse("The PTK is {$talentRequest->status}: only a posted vacancy can be edited.", 409);

		$changes = $request->safe()->only(['tanggal_nonaktif', 'deskripsi']);
		if (isset($changes['tanggal_nonaktif']) && $changes['tanggal_nonaktif'] < $talentRequest->tanggal_aktif) {
			return response()->json(['success' => false, 'message' => 'Job vacancy validation failed.',
				'data' => ['tanggal_nonaktif' => ['The last day cannot be before the posting day.']]], 400);
		}

		TrnJobVacancyModel::where('kode_talent_request', $kode)->firstOrFail()->update([...$changes, 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => TalentRequest::detail(TalentRequest::find($kode), TalentRequest::approversOf([$kode])->get($kode)), 'message' => 'Job vacancy updated successfully.']);
	}

	/** 403 unless the logged-in HR user currently holds the Talent Management Manager slot (publishing to the web portal is theirs). */
	private function onlyTalentManagementManager(Request $request, string $what)
	{
		if (OfferingRoles::isTalentManagementManager($this->nik($request))) return null;

		return $this->jsonFalse("Only the Talent Management Manager can $what.", 403);
	}

	/** A row of the vacancy list. */
	private function row(object $talentRequest, array $counts, array $uraian): array
	{
		$pick = fn($kode, $nama) => $kode === null ? null : ['kode' => $kode, 'nama' => $nama];

		return [
			'job_id' => $talentRequest->job_id,
			'kode_talent_request' => $talentRequest->kode,
			'status' => $talentRequest->status,
			'posisi' => $pick($talentRequest->posisi_kode, $talentRequest->posisi_nama),
			'department' => $pick($talentRequest->department_kode, $talentRequest->department_nama),
			'lokasi' => $talentRequest->lokasi_kode === null ? null : [...$pick($talentRequest->lokasi_kode, $talentRequest->lokasi_nama), 'grup' => $pick($talentRequest->lokasi_grup_kode, $talentRequest->lokasi_grup_nama)],
			'perusahaan' => $pick($talentRequest->kode_perusahaan, $talentRequest->perusahaan_nama),
			'group_company' => $pick($talentRequest->grup_bisnis_kode, $talentRequest->grup_bisnis_nama),
			'business_unit' => $pick($talentRequest->unit_bisnis_kode, $talentRequest->unit_bisnis_nama),
			'tipe_karyawan' => $pick($talentRequest->kode_tipe_karyawan, $talentRequest->tipe_karyawan_nama),
			'tanggal_posting' => TalentRequest::postingDate($talentRequest),
			// when the hiring manager needs the person (PTK form)
			'tanggal_dibutuhkan' => $talentRequest->tanggal_dibutuhkan,
			'tanggal_aktif' => $talentRequest->tanggal_aktif,
			'tanggal_nonaktif' => $talentRequest->tanggal_nonaktif,
			'aktif' => TalentRequest::isActive($talentRequest),
			'recruiter' => $talentRequest->nik_recruiter === null ? null : ['nik' => $talentRequest->nik_recruiter, 'nama' => $talentRequest->recruiter_nama],
			'deskripsi' => $talentRequest->deskripsi,
			'uraian_pekerjaan' => $uraian,
			'posted_at' => $talentRequest->posted_at,
			'applicants' => $counts['applicants'],
			'in_process' => $counts['in_process'],
			// recruitment redesign (2026-11-29): the whole funnel of the vacancy and its seats
			'counts' => $counts,
			'jumlah_kebutuhan' => (int) $talentRequest->jumlah_kebutuhan,
		];
	}
}
