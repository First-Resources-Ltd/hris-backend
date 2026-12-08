<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\AppliedCandidateStatus;
use App\Recruitment\Http\Requests\AppliedCandidateRequest;
use App\Recruitment\Http\Requests\ToPoolRequest;
use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnTalentPoolModel;
use App\Recruitment\Support\CandidateElsewhere;
use App\Recruitment\Support\OrgSlots;
use App\Recruitment\Support\RecruiterScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Applicants (trn_applied_candidate). The system filter marks them shortlisted; HR picks from that list. */
class AppliedCandidateController extends BaseController
{
	/**
	 * GET /applied-candidates?status=&kode_talent_request=&search=&per_page= — status=shortlisted leaves out applicants HR already
	 * picked (they are candidates now) and the ones saved to the talent pool. Each row has `diproses_di`: the candidate the same
	 * person already is for another application while in process or completed (CandidateElsewhere), else null. Such an applicant
	 * cannot be picked (POST /candidates answers 409). reviewed=0|1 filters on the read mark (reviewed_at); each row also has
	 * `reviewed_by_nama` and `lamaran_lain` (the person's other applications, by email).
	 */
	public function index(Request $request, RecruiterScope $scope)
	{
		$query = TrnAppliedCandidateModel::query()
			// a recruiter sees the applicants of their own PTKs only
			->when(!$scope->seesAll($request, 'recruitment_candidate_database'), fn($q) => $q->whereIn('kode_talent_request', $scope->ownPtkCodes($request)))
			->when($request->query('status'), fn($q, $status) => $q->where('status', $status))
			->when($request->query('kode_talent_request'), fn($q, $kode) => $q->where('kode_talent_request', $kode))
			->when($request->has('reviewed'), fn($q) => $request->boolean('reviewed') ? $q->whereNotNull('reviewed_at') : $q->whereNull('reviewed_at'))
			// quick filters (recruitment redesign 2026-11-29): fresh graduates only, or at least min_experience years
			->when($request->boolean('fresh_graduate'), fn($q) => $q->where('is_fresh_graduate', true))
			->when(is_numeric($request->query('min_experience')), fn($q) => $q->where('tahun_pengalaman', '>=', (float) $request->query('min_experience')))
			// a picked applicant is a candidate in the recruitment process now (or released to the talent pool), so it must not
			// show in the shortlist; the same for an applicant HR saved to the pool without picking it (to-pool)
			->when($request->query('status') === AppliedCandidateStatus::Shortlisted->value,
				fn($q) => $q->whereNull('kode_talent_pool')->whereDoesntHave('candidate'))
			// Rejected (UAT 2026-11-30): a rejected applicant moved to the candidate pool leaves the list
			->when($request->query('status') === AppliedCandidateStatus::Rejected->value, fn($q) => $q->whereNull('kode_talent_pool'))
			->when($request->query('search'), function ($q, $search) {
				$q->where(fn($q) => $q
					->where('nama_depan', 'like', "%$search%")
					->orWhere('nama_belakang', 'like', "%$search%")
					->orWhere('email', 'like', "%$search%"));
			})
			->orderByDesc('created_at');

		$page = $query->with(['reviewedByBiodata:nik,nama', 'rejectedByBiodata:nik,nama', 'alasanReject:kode,nama'])->paginate($this->perPage($request));
		$emails = $page->getCollection()->pluck('email')->filter()->map(fn($e) => strtolower(trim($e)))->unique()->all();
		$applications = $emails ? TrnAppliedCandidateModel::whereIn(DB::raw('LOWER(TRIM(email))'), $emails)
			->groupBy(DB::raw('LOWER(TRIM(email))'))->selectRaw('LOWER(TRIM(email)) AS e, COUNT(*) AS n')->pluck('n', 'e') : collect();
		// a picked applicant is its own candidate: nothing to show
		$page->getCollection()->transform(function ($applicant) use ($applications) {
			$applicant->setAttribute('diproses_di',
				TrnCandidateModel::where('kode_applied_candidate', $applicant->kode)->exists() ? null : CandidateElsewhere::of($applicant));
			$applicant->setAttribute('reviewed_by_nama', $applicant->reviewedByBiodata?->nama);
			$applicant->setAttribute('rejected_by_nama', $applicant->rejectedByBiodata?->nama);
			$applicant->setAttribute('alasan_reject_nama', $applicant->alasanReject?->nama);
			$applicant->setAttribute('lamaran_lain', max(0, (int) ($applications[strtolower(trim((string) $applicant->email))] ?? 1) - 1));

			return $applicant->makeHidden('reviewedByBiodata');
		});

		return $this->jsonPaginated($page);
	}

	/**
	 * POST /applied-candidates/review {kode: [ACAND...], reviewed: true|false} — marks the applicants' CVs as read (or unread
	 * again) so nobody reads them twice. Applicants of PTKs outside a recruiter's scope are left out (403 when none is left).
	 */
	public function review(Request $request, RecruiterScope $scope)
	{
		$data = $request->validate([
			'kode' => ['required', 'array', 'min:1', 'max:200'],
			'kode.*' => ['string', 'max:20'],
			'reviewed' => ['sometimes', 'boolean'],
		]);
		$kodes = TrnAppliedCandidateModel::whereIn('kode', $data['kode'])
			->when(!$scope->seesAll($request, 'recruitment_candidate_database'), fn($q) => $q->whereIn('kode_talent_request', $scope->ownPtkCodes($request)))
			->pluck('kode')->all();
		if (!$kodes) return $this->jsonFalse('None of these applicants belong to your PTKs.', 403);

		$changed = TrnAppliedCandidateModel::markReviewed($kodes, $this->nik($request), $data['reviewed'] ?? true);

		return $this->jsonTrue([
			'data' => TrnAppliedCandidateModel::whereIn('kode', $kodes)->with('reviewedByBiodata:nik,nama')->get(['kode', 'reviewed_at', 'reviewed_by'])
				->map(fn($a) => ['kode' => $a->kode, 'reviewed_at' => $a->reviewed_at?->format('Y-m-d H:i:s'), 'reviewed_by' => $a->reviewed_by, 'reviewed_by_nama' => $a->reviewedByBiodata?->nama]),
			'changed' => $changed,
			'message' => ($data['reviewed'] ?? true) ? 'Marked as reviewed.' : 'Marked as not reviewed.',
		]);
	}

	/** GET /applied-candidates/{kode} — includes the candidate row if HR has picked this applicant. */
	public function show(TrnAppliedCandidateModel $appliedCandidate)
	{
		return $this->jsonTrue(['data' => $appliedCandidate->load('candidate')]);
	}

	/** GET /applied-candidates/{kode}/cv — the CV the applicant uploaded. */
	public function cv(TrnAppliedCandidateModel $appliedCandidate)
	{
		return $this->downloadCv($appliedCandidate->cv_url);
	}

	/** POST /applied-candidates — kode (ACAND...) is generated. */
	public function store(AppliedCandidateRequest $request)
	{
		$nik = $this->nik($request);
		$appliedCandidate = TrnAppliedCandidateModel::createWithKode([
			...$request->validated(),
			'created_by' => $nik,
			'updated_by' => $nik,
		]);

		return $this->jsonTrue(['data' => $appliedCandidate->refresh(), 'message' => 'Applied candidate created successfully.']);
	}

	/**
	 * POST /applied-candidates/{kode}/to-pool — HR saves an applicant to the talent pool without picking it: a pool row
	 * is created from the applicant (a blacklisted email stays blacklisted, as in release) and the applicant is marked
	 * (kode_talent_pool), so it leaves the Shortlisted list. 409 when the applicant was picked (use /candidates/{kode}/release),
	 * was saved before, or its email is already in the pool for the same PTK. nama_jabatan_ptk and nama_organisasi_ptk are optional:
	 * left out, they are the position and the department of the PTK's structure slot; 422 when the PTK has none.
	 */
	public function toPool(ToPoolRequest $request, TrnAppliedCandidateModel $appliedCandidate)
	{
		$nik = $this->nik($request);
		$data = $request->validated();

		$result = DB::transaction(function () use ($appliedCandidate, $data, $nik) {
			// the row lock makes a double submit wait here, then see the marker the first request set
			$applicant = TrnAppliedCandidateModel::lockForUpdate()->findOrFail($appliedCandidate->kode);

			if ($applicant->candidate()->exists()) return 'This applicant has been picked by HR. Use Release in Recruitment Process instead.';
			if ($applicant->kode_talent_pool !== null
				|| TrnTalentPoolModel::existsForPtk($applicant->email, $applicant->kode_talent_request)) {
				return 'Already in the candidate pool for this PTK.';
			}

			// position and organization left out (or blank): take them from the PTK, as the PTK shows them
			if (blank($data['nama_jabatan_ptk'] ?? null) || blank($data['nama_organisasi_ptk'] ?? null)) {
				$names = OrgSlots::namesForTalentRequest($applicant->kode_talent_request);
				if ($names === null) return ['status' => 422, 'message' => 'The PTK of this applicant has no position or organization name. Send nama_jabatan_ptk and nama_organisasi_ptk.'];
				$data = [
					...$data,
					'nama_jabatan_ptk' => blank($data['nama_jabatan_ptk'] ?? null) ? $names['nama_jabatan_ptk'] : $data['nama_jabatan_ptk'],
					'nama_organisasi_ptk' => blank($data['nama_organisasi_ptk'] ?? null) ? $names['nama_organisasi_ptk'] : $data['nama_organisasi_ptk'],
				];
			}

			$talentPool = TrnTalentPoolModel::createForEmail([
				...$data,
				'talent_request_id' => $applicant->kode_talent_request,
				'nama' => trim("{$applicant->nama_depan} {$applicant->nama_belakang}"),
				'email' => $applicant->email,
				'no_hp' => $applicant->no_hp,
				'is_manual_input' => false,
				'active' => $data['active'] ?? true,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			$applicant->update(['kode_talent_pool' => $talentPool->id, 'updated_by' => $nik]);
			// a decision means the CV was read
			TrnAppliedCandidateModel::markReviewed([$applicant->kode], $nik);

			return $talentPool;
		});

		if (is_string($result)) return $this->jsonFalse($result, 409);
		if (is_array($result)) return $this->jsonFalse($result['message'], $result['status']);

		return $this->jsonTrue([
			'data' => ['applied_candidate' => $appliedCandidate->refresh(), 'talent_pool' => $result->refresh()],
			'message' => 'Applicant saved to the talent pool.',
		]);
	}

	/**
	 * POST /applied-candidates/{kode}/reject {kode_alasan, catatan?} — the recruiter rejects an applicant (Applicants or Shortlisted,
	 * UAT 2026-11-30): status rejected with a `reject` reason (notes required when the reason needs them). It shows in Candidate
	 * Database → Rejected, from where Add to Candidate Pool (to-pool) still works. 409 when it was picked, saved to the pool or
	 * rejected before.
	 */
	public function reject(Request $request, TrnAppliedCandidateModel $appliedCandidate)
	{
		$data = $request->validate([
			'kode_alasan' => ['required', 'string', \Illuminate\Validation\Rule::exists('talent_recruitment.mst_alasan', 'kode')->where('aktif', 1)->where('kategori', 'reject')],
			'catatan' => ['nullable', 'string', 'max:1000'],
		], ['kode_alasan.exists' => 'Pick one of the reject reasons.']);
		$catatan = trim((string) ($data['catatan'] ?? '')) ?: null;
		if ($catatan === null && \App\Recruitment\Models\MstAlasanModel::whereKey($data['kode_alasan'])->value('wajib_catatan')) {
			return $this->jsonFalse(['message' => 'This reason needs notes: write the reason in the notes.', 'data' => ['catatan' => ['This reason needs notes.']]], 400);
		}
		$nik = $this->nik($request);

		$failed = DB::transaction(function () use ($appliedCandidate, $data, $catatan, $nik) {
			$applicant = TrnAppliedCandidateModel::lockForUpdate()->findOrFail($appliedCandidate->kode);
			if ($applicant->candidate()->exists()) return 'This applicant has been picked by HR: fail them in Recruitment Process instead.';
			if ($applicant->kode_talent_pool !== null) return 'This applicant is already in the candidate pool.';
			if ($applicant->status === AppliedCandidateStatus::Rejected) return 'This applicant was rejected before.';

			$applicant->update([
				'status' => AppliedCandidateStatus::Rejected, 'rejected_at' => now(resolve('app_timezone')), 'rejected_by' => $nik,
				'kode_alasan_reject' => $data['kode_alasan'], 'catatan_reject' => $catatan, 'updated_by' => $nik,
			]);
			// a decision means the CV was read
			TrnAppliedCandidateModel::markReviewed([$applicant->kode], $nik);

			return null;
		});
		if ($failed) return $this->jsonFalse($failed, 409);

		return $this->jsonTrue(['data' => $appliedCandidate->refresh(), 'message' => 'Applicant rejected.']);
	}

	/** PUT/PATCH /applied-candidates/{kode} */
	public function update(AppliedCandidateRequest $request, TrnAppliedCandidateModel $appliedCandidate)
	{
		$data = $request->validated();

		// a picked applicant was copied to trn_candidate, so it has to stay shortlisted
		$backToApplied = ($data['status'] ?? null) === AppliedCandidateStatus::Applied->value;
		if ($backToApplied && $appliedCandidate->candidate()->exists()) {
			return $this->jsonFalse('This applicant has been picked by HR and must stay shortlisted.', 409);
		}
		if (array_key_exists('catatan_screening', $data)) {
			// once picked, the notes are edited on the screening step (PUT /candidates/{kode}/screening-notes), where they lock at Confirm
			if ($appliedCandidate->candidate()->exists()) {
				return $this->jsonFalse('This applicant is in the recruitment process: edit the screening notes on the screening step.', 409);
			}
			$data['catatan_screening'] = trim((string) $data['catatan_screening']) ?: null;
		}

		$appliedCandidate->update([...$data, 'updated_by' => $this->nik($request)]);
		if (($data['status'] ?? null) === AppliedCandidateStatus::Shortlisted->value) {
			TrnAppliedCandidateModel::markReviewed([$appliedCandidate->kode], $this->nik($request));
		}

		return $this->jsonTrue(['data' => $appliedCandidate->refresh(), 'message' => 'Applied candidate updated successfully.']);
	}

	/** DELETE /applied-candidates/{kode} — not allowed once HR has picked the applicant. */
	public function destroy(TrnAppliedCandidateModel $appliedCandidate)
	{
		if ($appliedCandidate->candidate()->exists()) {
			return $this->jsonFalse('This applicant has been picked by HR and cannot be deleted.', 409);
		}

		return $this->deleteOrConflict($appliedCandidate, 'Applied candidate');
	}
}
