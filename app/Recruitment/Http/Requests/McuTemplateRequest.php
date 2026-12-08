<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * /mcu-template: the examinations (ordered, each with an optional age the candidate must be above), and the PTKs and
 * recruiters it is assigned to (a PTK or recruiter on another template moves here). copy_from copies another template's
 * examinations on create.
 */
class McuTemplateRequest extends ApiRequest
{
	protected string $label = 'MCU template';

	public function rules(): array
	{
		return [
			'nama' => [$this->isCreate() ? 'required' : 'sometimes', 'string', 'max:150'],
			'is_default' => ['sometimes', 'boolean'],
			'items' => ['sometimes', 'array'],
			'items.*.nama' => ['required', 'string', 'max:255'],
			'items.*.usia_di_atas' => ['nullable', 'integer', 'between:1,99'],
			'ptk' => ['sometimes', 'array'],
			'ptk.*' => ['string', 'distinct', Rule::exists('talent_recruitment.trn_talent_request', 'kode')],
			'recruiters' => ['sometimes', 'array'],
			'recruiters.*' => ['string', 'distinct', Rule::exists('hr_master_2026.mst_biodata', 'nik')],
			'copy_from' => $this->isCreate()
				? ['nullable', 'integer', Rule::exists('talent_recruitment.mst_mcu_template', 'id')]
				: ['prohibited'],
		];
	}
}
