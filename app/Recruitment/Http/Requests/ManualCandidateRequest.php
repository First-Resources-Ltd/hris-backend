<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * POST /candidates/manual (HRIS Manual Input, UAT 2026-12-01): the recruiter fills the career site's application form for the
 * candidate (the same profile fields and the CV as POST /apply). Differences from ApplyRequest: any PTK of the recruiter, posted or
 * not (the controller refuses a finished one), and any active candidate source, not only the ones the career site shows.
 * ApplyRequest itself (the portal) is unchanged.
 */
class ManualCandidateRequest extends ApplyRequest
{
	protected string $label = 'Manual input';

	public function rules(): array
	{
		return [
			...parent::rules(),
			'kode_talent_request' => ['required', 'string', 'max:13', Rule::exists('talent_recruitment.trn_talent_request', 'kode')],
			'kode_sumber_kandidat' => ['required', 'string', Rule::exists('talent_recruitment.mst_sumber_kandidat', 'kode')->where('aktif', true)],
		];
	}

	public function messages(): array
	{
		return [
			...parent::messages(),
			'kode_talent_request.exists' => 'The PTK does not exist.',
		];
	}
}
