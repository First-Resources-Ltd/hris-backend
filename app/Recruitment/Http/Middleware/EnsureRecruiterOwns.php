<?php

namespace App\Recruitment\Http\Middleware;

use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\RecruiterScope;
use Closure;
use Illuminate\Http\Request;

/**
 * Refuses (403) a record of the URL that belongs to another recruiter's PTK, unless the caller holds the feature's view_all.
 * Runs after ValidateBearerToken (the NIK) and after route model binding (the record is already loaded).
 * Spec: docs/superpowers/specs/2026-11-21-recruiter-scope-design.md.
 *
 * - {candidate} and its children ({interview}, {mcu}, {technicalTest}, {onboarding}, {offering}, {documentAdministration}) go by
 *   the PTK of the candidate: feature recruitment_process.
 * - {appliedCandidate} goes by its PTK: feature recruitment_candidate_database. {talentPool} is shared by every recruiter (2026-11-29):
 *   the pool is not tied to a PTK, and Process is still limited by the PTK it names (kode_talent_request).
 * - {kode} of talent-requests/{kode}/... is the PTK itself: feature recruitment_employee_request.
 * - A body (or query) field naming a record, `kode_applied_candidate` (pick an applicant) or `kode_candidate` (schedule for a candidate), goes
 *   by that record's PTK; an unknown code has none, so a recruiter is refused.
 * - A body (or query) field `kode_talent_request` (add an applicant or an interview for a PTK) is the PTK itself: feature recruitment_employee_request.
 * - Payroll's C&B people (RecruiterScope::seesOffering) may GET a candidate at offering and its children, whoever the recruiter is,
 *   and do the offering step on it, the onboarding's HRIS data and its Pass / Fail (worksOffering).
 * - Candidate PDC editors (recruitment_candidate_personal_data_center.edit) read any candidate and change its profile (editsPersonalData).
 * - A route that carries its own `access:` key (C&B proposal and approval, used by payroll people who are nobody's recruiter) is left alone.
 */
class EnsureRecruiterOwns
{
	/** route parameter => feature whose view_all lifts the limit */
	private const PARAMETERS = [
		'candidate' => 'recruitment_process',
		'interview' => 'recruitment_process',
		'mcu' => 'recruitment_process',
		'technicalTest' => 'recruitment_process',
		'onboarding' => 'recruitment_process',
		'offering' => 'recruitment_process',
		'documentAdministration' => 'recruitment_process',
		'appliedCandidate' => 'recruitment_candidate_database',
	];

	public function __construct(private RecruiterScope $scope)
	{
	}

	public function handle(Request $request, Closure $next)
	{
		$route = $request->route();
		if (!$route || $this->hasOwnAccessKey($route->gatherMiddleware())) return $next($request);

		foreach ($this->guarded($request) as [$feature, $kodeTalentRequest, $candidateOf]) {
			if ($this->scope->seesAll($request, $feature) || $this->scope->ownsPtk($request, $kodeTalentRequest)) continue;
			if ($this->readsOffering($request, $feature, $candidateOf) || $this->worksOffering($request, $feature, $candidateOf)) continue;
			if ($this->editsPersonalData($request, $feature)) continue;

			return response()->json(['success' => false, 'data' => [], 'message' => 'This record belongs to another recruiter.'], 403);
		}

		return $next($request);
	}

	/**
	 * The records of the URL as [feature, PTK code, candidate code] (the candidate only for a candidate or its child).
	 *
	 * @return array<int, array{0: string, 1: ?string, 2: ?callable}>
	 */
	private function guarded(Request $request): array
	{
		$route = $request->route();
		$pairs = [];

		foreach (self::PARAMETERS as $name => $feature) {
			if (!$route->hasParameter($name)) continue;
			$record = $route->parameter($name);
			// the candidate is looked up only when the PTK rule refused (candidateOf may query the database)
			$pairs[] = [$feature, $this->ptkOf($record), fn() => $this->candidateOf($record)];
		}

		if ($route->hasParameter('kode') && str_starts_with($route->uri(), 'talent-requests/')) {
			$pairs[] = ['recruitment_employee_request', (string) $route->parameter('kode'), null];
		}

		$ptk = $request->input('kode_talent_request');
		if (is_string($ptk) && $ptk !== '') {
			$pairs[] = ['recruitment_employee_request', $ptk, null];
		}

		$applicant = $request->input('kode_applied_candidate');
		if (is_string($applicant) && $applicant !== '') {
			$pairs[] = ['recruitment_candidate_database', TrnAppliedCandidateModel::find($applicant)?->kode_talent_request, null];
		}

		$candidate = $request->input('kode_candidate');
		if (is_string($candidate) && $candidate !== '') {
			$pairs[] = ['recruitment_process', TrnCandidateModel::find($candidate)?->kode_talent_request, fn() => $candidate];
		}

		return $pairs;
	}

	/** The PTK of a bound record: its own kode_talent_request, else the one of its candidate. A record with neither has none. */
	private function ptkOf(mixed $record): ?string
	{
		if (!is_object($record)) return null;

		return $record->kode_talent_request ?? $record->candidate?->kode_talent_request;
	}

	/** The candidate code of a bound candidate, of its child record or of the applicant it was picked from; null otherwise. */
	private function candidateOf(mixed $record): ?string
	{
		if ($record instanceof TrnCandidateModel) return $record->kode;
		// the applicant behind a candidate (its Profile Form answers)
		if ($record instanceof TrnAppliedCandidateModel) return TrnCandidateModel::where('kode_applied_candidate', $record->kode)->value('kode');
		if (!is_object($record)) return null;

		return $record->kode_candidate ?? null;
	}

	/** Payroll's C&B people may read (GET) a candidate at offering, its records and its applicant, whoever its recruiter is. */
	private function readsOffering(Request $request, string $feature, ?callable $candidateOf): bool
	{
		if (!in_array($feature, ['recruitment_process', 'recruitment_candidate_database'], true) || !$candidateOf || !$request->isMethod('GET')
			|| !$this->scope->seesOffering($request)) return false;
		$kodeCandidate = $candidateOf();

		return $kodeCandidate !== null && TrnCandidateModel::whereKey($kodeCandidate)->atOffering()->exists();
	}

	/**
	 * Payroll's C&B people do the offering step (the user's call, 2026-11-24): on a candidate at offering they may start and cancel
	 * an offer, review the forms of the offering step (and the administration documents when that form is on the offering step), and
	 * pass or fail the offering step. Offer versions and letters (offering-proposals/{id}) are not guarded at all.
	 */
	private function worksOffering(Request $request, string $feature, ?callable $candidateOf): bool
	{
		if ($feature !== 'recruitment_process' || !$candidateOf || !$this->scope->seesOffering($request)) return false;
		$kodeCandidate = $candidateOf();
		if ($kodeCandidate === null) return false;
		$candidate = TrnCandidateModel::whereKey($kodeCandidate)->atOffering()->first();
		if (!$candidate) return false;

		$route = $request->route();
		$uri = $route->uri();
		$offering = RecruitmentStep::Offering;

		return match (true) {
			$route->hasParameter('offering'), str_ends_with($uri, 'candidates/{candidate}/offerings') => true,
			str_ends_with($uri, 'candidates/{candidate}/steps/{tahapan}/result') => $route->parameter('tahapan') === $offering->value,
			str_ends_with($uri, 'candidates/{candidate}/forms/{jenisForm}/review') => $this->stepOfForm($candidate, (string) $route->parameter('jenisForm')) === $offering,
			$route->hasParameter('documentAdministration') => $this->stepOfForm($candidate, 'administration_form') === $offering,
			// payroll fills the onboarding's HRIS data and passes or fails it (2026-11-26); the costs stay the recruiter's
			$route->hasParameter('onboarding') => !str_contains($uri, '/cost-'),
			str_ends_with($uri, 'candidates/{candidate}/bpjs-kes-tambahan') => true,
			default => false,
		};
	}

	/**
	 * The Candidate Personal Data Center (recruitment_candidate_personal_data_center.edit, 2026-11-24): its editors read any candidate
	 * and change its profile (the candidate row, detail, families, trainings, job experiences and references), not its process.
	 */
	private function editsPersonalData(Request $request, string $feature): bool
	{
		if ($feature !== 'recruitment_process' || !$this->scope->editsPersonalData($request)) return false;
		if ($request->isMethod('GET')) return true;

		return (bool) preg_match('#candidates/\{candidate\}(/detail|/(families|trainings|job-experiences|references)(/\{id\})?)?$#', $request->route()->uri());
	}

	/** The step a candidate's form is on: by its kind (jenis_form) or, for a custom form, its kode_form. */
	private function stepOfForm(TrnCandidateModel $candidate, string $form): ?RecruitmentStep
	{
		return $candidate->forms()->where(fn($q) => $q->where('jenis_form', $form)->orWhere('kode_form', $form))->first()?->tahapan;
	}

	/** @param array<int, mixed> $middleware */
	private function hasOwnAccessKey(array $middleware): bool
	{
		foreach ($middleware as $name) {
			// the alias as written on the route, or the class it resolves to
			if (is_string($name) && (str_starts_with($name, 'access:') || str_starts_with($name, CheckAccess::class . ':'))) return true;
		}

		return false;
	}
}
