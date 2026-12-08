<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * POST /talent-pools/{id}/process. kode_domisili, no_hp and kode_sumber_kandidat fill what a row entered by hand lacks for
 * the new applicant (the controller says which are missing); a row with an earlier application takes them from it.
 */
class PoolProcessRequest extends ApiRequest
{
	protected string $label = 'Process from candidate pool';

	public function rules(): array
	{
		return [
			'kode_talent_request' => ['required', 'string', 'max:13'],
			// no portal account for the email yet: create one now, or HR completes the forms and documents
			'create_account' => ['sometimes', 'boolean'],
			'kode_domisili' => ['nullable', 'string', Rule::exists('hr_master_2026.mst_provinsi', 'kode')],
			'no_hp' => ['nullable', 'string', 'max:20'],
			'kode_sumber_kandidat' => ['nullable', 'string', Rule::exists('talent_recruitment.mst_sumber_kandidat', 'kode')->where('aktif', true)],
		];
	}
}
