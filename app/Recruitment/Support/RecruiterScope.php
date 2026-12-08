<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\TrnJobVacancyModel;
use Illuminate\Http\Request;

/**
 * What a recruiter may see. A caller holding hris_web.recruitment.<feature>.view_all sees every row of that feature (managers); any
 * other caller sees only the PTKs where they are the assigned recruiter (trn_job_vacancy.nik_recruiter) and what hangs on them.
 * Spec: docs/superpowers/specs/2026-11-21-recruiter-scope-design.md.
 *
 * Fails closed: when api-users-new gives no key list the caller is treated as a recruiter. It follows config('access.mode') like
 * the access middleware: only `enforce` narrows anything, so `off` and `log` leave every list as it was (rollout switch).
 */
class RecruiterScope
{
	/** Does this caller see every row of the feature (recruitment_process, recruitment_employee_request, ...)? */
	public function seesAll(Request $request, string $feature): bool
	{
		return $this->holds($request, "$feature.view_all");
	}

	/**
	 * Is the caller one of payroll's C&B people: holds recruitment_cnb_proposal.view but not recruitment_process.view (nobody's
	 * recruiter)? They see the candidates at offering of every PTK (TrnCandidateModel::atOffering) and do the offering step on them
	 * (EnsureRecruiterOwns: every GET of such a candidate, plus the offering actions); the C&B proposal routes carry their own key.
	 */
	public function seesOffering(Request $request): bool
	{
		return $this->holds($request, 'recruitment_cnb_proposal.view') && !$this->holds($request, 'recruitment_process.view');
	}

	/** Does the caller verify PTKs for OD (recruitment_employee_request.od_verify)? OD sees every PTK in Employee Request. */
	public function verifiesOd(Request $request): bool
	{
		return $this->holds($request, 'recruitment_employee_request.od_verify');
	}

	/** May the caller edit a candidate's personal data from the Candidate Personal Data Center, whoever its recruiter is? */
	public function editsPersonalData(Request $request): bool
	{
		return $this->holds($request, 'recruitment_candidate_personal_data_center.edit');
	}

	/**
	 * May the caller confirm ($approve) or reject the candidate's C&B form? The recruiter's job (UAT 2026-12-01): holders of
	 * recruitment_process.confirm_form / reject_form; payroll only reads the form for the C&B proposal.
	 */
	public function reviewsCnbForm(Request $request, bool $approve): bool
	{
		return $this->holds($request, 'recruitment_process.' . ($approve ? 'confirm_form' : 'reject_form'));
	}

	/**
	 * May the caller edit the candidate's C&B form and add lines to it (payroll, UAT 2026-12-02): holders of
	 * recruitment_cnb_proposal.create. Payroll edits between the recruiter's confirmation and its own (UAT 2026-12-03).
	 */
	public function editsCnbForm(Request $request): bool
	{
		return $this->holds($request, 'recruitment_cnb_proposal.create');
	}

	/** May the caller approve or send back CVs in the Shortlist (and read screening notes)? Holders of recruitment_shortlist.approve. */
	public function approvesScreening(Request $request): bool
	{
		return $this->holds($request, 'recruitment_shortlist.approve');
	}

	/**
	 * May the caller approve or send back a C&B proposal? Holders of recruitment_cnb_approval.approve (the VP HR APPROVER role in User
	 * Access, the user's call 2026-11-24), not the holder of the VP HR slot in the organisation structure.
	 */
	public function decidesCnb(Request $request): bool
	{
		return $this->holds($request, 'recruitment_cnb_approval.approve');
	}

	/**
	 * May the caller pass the onboarding (Pass = send to HRIS) and fill its HRIS data? Holders of recruitment_process.post_onboarding
	 * (payroll, the user's call 2026-11-26), whoever the PTK's recruiter is.
	 */
	public function passesOnboarding(Request $request): bool
	{
		return $this->holds($request, 'recruitment_process.post_onboarding');
	}

	/** May the caller fail the onboarding? Holders of recruitment_process.cancel_onboarding (payroll, 2026-11-26). */
	public function failsOnboarding(Request $request): bool
	{
		return $this->holds($request, 'recruitment_process.cancel_onboarding');
	}

	/** Does the caller hold hris_web.recruitment.<featureAction> (e.g. `recruitment_process.post_any`)? Same modes and fail-closed rule as seesAll. */
	private function holds(Request $request, string $featureAction): bool
	{
		if (config('access.mode') !== 'enforce') return true;

		$nik = $request->attributes->get('nik');
		if ($nik === null || $nik === '') return false;

		$keys = AccessKeys::of((string) $nik, (string) $request->bearerToken());

		return $keys !== null && in_array("hris_web.recruitment.$featureAction", $keys, true);
	}

	/**
	 * The codes of the PTKs the caller is the recruiter of, read once per request.
	 *
	 * @return array<int, string>
	 */
	public function ownPtkCodes(Request $request): array
	{
		if (!$request->attributes->has('own_ptk_codes')) {
			$nik = (string) $request->attributes->get('nik');
			$codes = $nik === '' ? [] : TrnJobVacancyModel::where('nik_recruiter', $nik)->pluck('kode_talent_request')->all();
			$request->attributes->set('own_ptk_codes', array_values(array_unique($codes)));
		}

		return $request->attributes->get('own_ptk_codes');
	}

	/** Is the PTK one of the caller's? A record with no PTK code is nobody's. */
	public function ownsPtk(Request $request, ?string $kodeTalentRequest): bool
	{
		return $kodeTalentRequest !== null && $kodeTalentRequest !== '' && in_array($kodeTalentRequest, $this->ownPtkCodes($request), true);
	}

	/**
	 * May the caller act as the recruiter of a PTK (Accept, the bulk PKWTT)? Yes when the PTK has no recruiter, when they are that
	 * recruiter, or when they hold recruitment_process.post_any (managers). $recruiter is the PTK's nik_recruiter.
	 */
	public function mayActAsRecruiter(Request $request, ?string $recruiter): bool
	{
		if ($recruiter === null || $recruiter === (string) $request->attributes->get('nik')) return true;

		return $this->holds($request, 'recruitment_process.post_any');
	}
}
