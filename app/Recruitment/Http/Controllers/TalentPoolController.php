<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Http\Requests\PoolProcessRequest;
use App\Recruitment\Http\Requests\TalentPoolRequest;
use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnTalentPoolModel;
use App\Recruitment\Models\TrnCandidateAccountModel;
use App\Recruitment\Support\CandidateElsewhere;
use App\Recruitment\Support\CandidatePick;
use App\Recruitment\Support\PoolProcess;
use App\Recruitment\Support\RecruiterScope;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Http\Request;
use App\Recruitment\Support\CandidateFiles;
use Illuminate\Support\Facades\DB;

/**
 * Released and blacklisted candidates (trn_talent_pool). Rows normally come from POST /candidates/{kode}/release;
 * POST here is for manual input. Blacklisting follows the email, so it has its own endpoints.
 */
class TalentPoolController extends BaseController
{
	/**
	 * GET /talent-pools?email=&blacklisted=0|1&talent_request_id=&search=&per_page= — inactive rows are left out.
	 * For the Process button (POST /talent-pools/{id}/process): pool_source released|applicant|manual, kode_candidate (the
	 * released candidate, whose own PTK continues), has_account (the email has a portal account) and needs (what a row entered
	 * by hand must be given: kode_domisili, no_hp, kode_sumber_kandidat).
	 */
	public function index(Request $request, RecruiterScope $scope)
	{
		$query = TrnTalentPoolModel::query()
			// the pool is not tied to a PTK: every recruiter sees all of it (2026-11-29); Process is limited by the PTK it names
			->where('active', true)
			// pool_source=released|applicant|manual (how the person came to the pool, as PoolProcess::source() tells it)
			->when($request->query('pool_source') === PoolProcess::APPLICANT, fn($q) => $q->whereHas('applicant'))
			->when($request->query('pool_source') === PoolProcess::MANUAL, fn($q) => $q->whereDoesntHave('applicant')->where('is_manual_input', true))
			->when($request->query('pool_source') === PoolProcess::RELEASED, fn($q) => $q->whereDoesntHave('applicant')->where('is_manual_input', false))
			->withExists('applicant as has_applicant')
			->when($request->query('email'), fn($q, $email) => $q->where('email', TrnTalentPoolModel::normaliseEmail($email)))
			->when($request->has('blacklisted'), fn($q) => $request->boolean('blacklisted')
				? $q->whereNotNull('blacklisted_at')
				: $q->whereNull('blacklisted_at'))
			->when($request->query('talent_request_id'), fn($q, $id) => $q->where('talent_request_id', $id))
			->when($request->query('search'), fn($q, $search) => $q->where('nama', 'like', "%$search%"))
			->orderByDesc('created_at');

		$page = $query->paginate($this->perPage($request));
		$this->withApplication($page->getCollection());
		$this->withProcessInfo($page->getCollection());

		return $this->jsonPaginated($page);
	}

	/**
	 * kode_applied_candidate on each row: the application (profile form) behind it, for View Detail (UAT 2026-11-27). The applicant
	 * saved to the row from Shortlisted, else for a released candidate the latest application with the row's email to the row's
	 * PTK; null for manual input.
	 */
	private function withApplication(\Illuminate\Support\Collection $rows): void
	{
		$saved = TrnAppliedCandidateModel::whereIn('kode_talent_pool', $rows->pluck('id')->all())->pluck('kode', 'kode_talent_pool');
		$released = $rows->filter(fn($r) => !isset($saved[$r->id]) && !$r->is_manual_input && $r->talent_request_id);
		$byPerson = $released->isEmpty() ? collect() : TrnAppliedCandidateModel::query()
			->whereIn('kode_talent_request', $released->pluck('talent_request_id')->unique()->all())
			->whereIn(DB::raw('LOWER(email)'), $released->pluck('email')->map(fn($e) => strtolower($e))->unique()->all())
			->orderBy('created_at')
			->get(['kode', 'kode_talent_request', 'email'])
			->keyBy(fn($a) => $a->kode_talent_request . '|' . strtolower($a->email));

		foreach ($rows as $row) {
			$row->setAttribute('kode_applied_candidate', $saved[$row->id]
				?? $byPerson->get($row->talent_request_id . '|' . strtolower((string) $row->email))?->kode);
		}
	}

	private function withProcessInfo(\Illuminate\Support\Collection $rows): void
	{
		$accounts = TrnCandidateAccountModel::whereIn('email', $rows->pluck('email')->filter()->map(fn($e) => TrnCandidateAccountModel::normalizeEmail($e))->unique()->all())
			->pluck('email')->flip();
		foreach ($rows as $row) {
			$source = PoolProcess::source($row);
			$released = $source === PoolProcess::RELEASED ? PoolProcess::releasedCandidate($row) : null;
			$row->setAttribute('pool_source', $source);
			$row->setAttribute('kode_candidate', $released?->kode);
			$row->setAttribute('has_account', isset($accounts[TrnCandidateAccountModel::normalizeEmail((string) $row->email)]));
			// the step the released candidate failed (the one Process to the same PTK opens again)
			$failed = $released ? collect($released->stepsWithProgress())->first(fn($s) => $s['progress'] === StepProgress::Failed) : null;
			$row->setAttribute('failed_step', $failed ? (is_object($failed['tahapan']) ? $failed['tahapan']->value : $failed['tahapan']) : null);
			// the same person in process (or hired) for another application: Process is refused (one PTK per person)
			$probe = new TrnAppliedCandidateModel(['email' => $row->email]);
			$row->setAttribute('diproses_di', CandidateElsewhere::of($probe, $row->no_identitas));
			$row->setAttribute('needs', $source === PoolProcess::MANUAL
				? array_values(array_filter([blank($row->kode_domisili) ? 'kode_domisili' : null, blank($row->no_hp) ? 'no_hp' : null,
					blank($row->kode_sumber_kandidat) ? 'kode_sumber_kandidat' : null]))
				: []);
		}
	}

	/** GET /talent-pools/{id} */
	public function show(TrnTalentPoolModel $talentPool)
	{
		return $this->jsonTrue(['data' => $talentPool->load('alasan')]);
	}

	/**
	 * POST /talent-pools — manual input; the id (TP...) is generated and a blacklisted email stays blacklisted.
	 * 409 when the email is already in the pool for the same PTK (rows without a PTK are not checked).
	 */
	public function store(TalentPoolRequest $request)
	{
		if (TrnTalentPoolModel::existsForPtk($request->validated('email'), $request->validated('talent_request_id'))) {
			return $this->jsonFalse('Already in the candidate pool for this PTK.', 409);
		}

		$nik = $this->nik($request);
		$cvPath = null;
		try {
			$talentPool = DB::transaction(function () use ($request, $nik, &$cvPath) {
				$row = TrnTalentPoolModel::createForEmail([
					'is_manual_input' => true,
					...$request->safe()->except('cv'),
					'created_by' => $nik,
					'updated_by' => $nik,
				]);
				// the CV, named after the pool row, like an applicant's (CandidateFiles)
				if ($request->hasFile('cv')) {
					$cvPath = CandidateFiles::store($request->file('cv'), CandidateFiles::CV, $row->id);
					if (!$cvPath) throw new \RuntimeException('The CV could not be saved.');
					$row->update(['cv_url' => $cvPath]);
				}

				return $row;
			});
		} catch (\Throwable $e) {
			if ($cvPath) CandidateFiles::delete($cvPath, 'cv');
			throw $e;
		}

		return $this->jsonTrue(['data' => $talentPool->refresh(), 'message' => 'Talent pool created successfully.']);
	}

	/** GET /talent-pools/{id}/cv — the CV of a manual entry (UAT 2026-11-30); 404 when it has none. */
	public function cv(TrnTalentPoolModel $talentPool)
	{
		return $this->downloadCv($talentPool->cv_url);
	}

	/** PUT/PATCH /talent-pools/{id} — the email cannot change (see TalentPoolRequest). A new `cv` replaces the old one. */
	public function update(TalentPoolRequest $request, TrnTalentPoolModel $talentPool)
	{
		$data = $request->safe()->except('cv');
		if ($request->hasFile('cv')) {
			$old = $talentPool->cv_url;
			$path = CandidateFiles::store($request->file('cv'), CandidateFiles::CV, $talentPool->id);
			if (!$path) return $this->jsonFalse('The CV could not be saved.', 500);
			$data['cv_url'] = $path;
			if ($old) CandidateFiles::delete($old, 'cv');
		}
		$talentPool->update([...$data, 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $talentPool->refresh(), 'message' => 'Talent pool updated successfully.']);
	}

	/** DELETE /talent-pools/{id} */
	public function destroy(TrnTalentPoolModel $talentPool)
	{
		return $this->deleteOrConflict($talentPool, 'Talent pool');
	}

	/**
	 * POST /talent-pools/{id}/blacklist — blacklists every row of this person: the rows with this row's email, and the
	 * rows with its KTP number + birth date when it has them (one hop).
	 */
	public function blacklist(Request $request, TrnTalentPoolModel $talentPool)
	{
		$changed = TrnTalentPoolModel::blacklistPerson($talentPool->email, $this->nik($request), $talentPool->no_identitas, $talentPool->tanggal_lahir?->format('Y-m-d'));

		return $this->jsonTrue([
			'data' => ['email' => $talentPool->email, 'rows_changed' => $changed],
			'message' => "Email {$talentPool->email} blacklisted.",
		]);
	}

	/** DELETE /talent-pools/{id}/blacklist — clears the blacklist on every row of this person (same rule as above). */
	public function unblacklist(Request $request, TrnTalentPoolModel $talentPool)
	{
		$changed = TrnTalentPoolModel::unblacklistPerson($talentPool->email, $this->nik($request), $talentPool->no_identitas, $talentPool->tanggal_lahir?->format('Y-m-d'));

		return $this->jsonTrue([
			'data' => ['email' => $talentPool->email, 'rows_changed' => $changed],
			'message' => "Email {$talentPool->email} removed from the blacklist.",
		]);
	}

	/**
	 * POST /talent-pools/{id}/process {kode_talent_request, create_account?, kode_domisili?, no_hp?, kode_sumber_kandidat?} — the
	 * recruiter puts the person of this row into Recruitment Process for a PTK (UAT 2026-11-27; replaces Move to Shortlisted):
	 * - a candidate released by a fail, back to the same PTK: the same candidate continues and the failed step opens again;
	 * - any other case (another PTK, an applicant saved from Shortlisted, a row entered by hand): a new applicant for the PTK is
	 *   picked into a new candidate starting from screening, with the earlier application's data (and portal profile).
	 * A row entered by hand needs kode_domisili, no_hp (when the row has none) and kode_sumber_kandidat: 422 {missing}. An email
	 * with a portal account keeps it (it now points at this candidate); without one create_account issues it, else HR completes
	 * the forms. The row leaves the pool. 409 when the row is inactive or blacklisted, the PTK is finished, or the person is in
	 * process elsewhere; 422 when the PTK has no recruitment template.
	 */
	public function process(PoolProcessRequest $request, TrnTalentPoolModel $talentPool)
	{
		$nik = $this->nik($request);
		$data = $request->validated();
		$ptk = $data['kode_talent_request'];

		if (!$talentPool->active) return $this->jsonFalse('This candidate is no longer in the candidate pool.', 409);
		if ($talentPool->blacklisted_at !== null) return $this->jsonFalse('This candidate is blacklisted. Remove the blacklist first.', 409);
		$ptkRow = TalentRequest::find($ptk);
		if (!$ptkRow) return $this->jsonFalse('PTK not found.', 404);
		if (in_array($ptkRow->status, TalentRequest::FINISHED, true)) return $this->jsonFalse("The PTK is {$ptkRow->status}: no more candidates can be processed into it.", 409);
		$template = TalentRequest::template($ptk);
		if (!$template) return $this->jsonFalse('No recruitment template applies to this PTK (its recruiter has none and there is no active default).', 422);

		$source = PoolProcess::source($talentPool);
		$released = $source === PoolProcess::RELEASED ? PoolProcess::releasedCandidate($talentPool) : null;
		$saved = $source === PoolProcess::APPLICANT ? $talentPool->applicant : null;
		$continue = $released && $released->kode_talent_request === $ptk;
		$from = $saved ?? ($released?->kode_applied_candidate ? TrnAppliedCandidateModel::find($released->kode_applied_candidate) : null);

		if (!$continue && !$from) {
			$missing = array_keys(array_filter([
				'kode_domisili' => blank($data['kode_domisili'] ?? null) && blank($talentPool->kode_domisili),
				'no_hp' => blank($data['no_hp'] ?? null) && blank($talentPool->no_hp),
				'kode_sumber_kandidat' => blank($data['kode_sumber_kandidat'] ?? null) && blank($talentPool->kode_sumber_kandidat),
			]));
			if ($missing) return response()->json(['success' => false, 'message' => 'Fill in the data the new applicant needs.', 'data' => ['missing' => $missing]], 422);
		}

		// one PTK at a time per person (the same check and lock as picking from Shortlisted)
		$person = $from ?? new TrnAppliedCandidateModel(['email' => $talentPool->email]);
		if (!$person->kode) $person->kode = '';
		$lock = CandidateElsewhere::lock($person, $talentPool->no_identitas);
		try {
			$elsewhere = CandidateElsewhere::of($person, $talentPool->no_identitas);
			if ($elsewhere) {
				return $this->jsonFalse(['message' => "This person is already {$elsewhere['status_rekrutmen']} as {$elsewhere['kode']} for {$elsewhere['kode_talent_request']}: they can be processed for another PTK only after failing or withdrawing there.",
					'data' => ['reason' => 'in_process_elsewhere', 'candidate' => $elsewhere]], 409);
			}

			[$candidate, $reopened] = DB::transaction(function () use ($talentPool, $data, $ptk, $template, $nik, $continue, $released, $saved, $from) {
				$row = TrnTalentPoolModel::lockForUpdate()->findOrFail($talentPool->id);
				if (!$row->active) abort(409, 'This candidate is no longer in the candidate pool.');

				if ($continue) {
					$reopened = PoolProcess::continue($released, $nik);
					$candidate = $released->refresh();
				} else {
					// the saved applicant itself when it applied to this PTK and was never picked, else a new applicant for the PTK
					$applicant = $saved && $saved->kode_talent_request === $ptk && !$saved->candidate()->exists()
						? $saved
						: PoolProcess::newApplicant($row, $ptk, $from, $data, $nik);
					if ($saved) $saved->update(['kode_talent_pool' => null, 'updated_by' => $nik]);
					$candidate = CandidatePick::create($applicant->kode, $template, $nik, PoolProcess::sourceOf($released), "From the candidate pool ({$row->id})");
					if ($released) PoolProcess::copyProfile($released, $candidate);
					$reopened = [];
				}
				$row->update(['active' => false, 'updated_by' => $nik]);

				return [$candidate, $reopened];
			});
		} finally {
			CandidateElsewhere::release($lock);
		}

		$account = PoolProcess::account($candidate, $request->boolean('create_account'), $nik);
		$message = $continue
			? 'The candidate continues in ' . $ptk . ($reopened ? ': ' . implode(', ', $reopened) . ' is open again.' : '.')
			: "The candidate starts from screening in $ptk.";
		$message .= match ($account['status']) {
			'linked' => ' Their portal account now shows this process.',
			'created' => ' A portal account was created and emailed to the candidate.',
			default => ' No portal account: HR completes the forms and documents.',
		};

		return $this->jsonTrue(['data' => [
			'kode_candidate' => $candidate->kode, 'continued' => $continue, 'reopened' => $reopened,
			'account_status' => $account['status'], 'account' => $account['account'] ?? null,
		], 'message' => $message]);
	}
}
