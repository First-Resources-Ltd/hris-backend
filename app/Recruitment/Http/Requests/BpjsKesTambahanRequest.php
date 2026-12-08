<?php

namespace App\Recruitment\Http\Requests;

/** PATCH /candidates/{kode}/bpjs-kes-tambahan {family_ids: []}: the family members added to the BPJS Kesehatan, at most 5. */
class BpjsKesTambahanRequest extends ApiRequest
{
	protected string $label = 'Additional BPJS Kesehatan';

	public function rules(): array
	{
		return [
			'family_ids' => ['present', 'array', 'max:5'],
			'family_ids.*' => ['integer', 'distinct'],
		];
	}

	public function messages(): array
	{
		return ['family_ids.max' => 'At most 5 family members can be added to the BPJS Kesehatan.'];
	}
}
