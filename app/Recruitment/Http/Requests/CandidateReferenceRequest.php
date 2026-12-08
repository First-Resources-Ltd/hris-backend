<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/** /candidates/{kode}/references */
class CandidateReferenceRequest extends ApiRequest
{
	protected string $label = 'Candidate reference';

	public function rules(): array
	{
		return [
			'nama' => [$this->requiredOnCreate(), 'string', 'max:100'],
			'kode_hubungan' => ['nullable', 'string', Rule::exists('talent_recruitment.mst_hubungan', 'kode')->where('aktif', 1)],
			'no_hp' => ['nullable', 'string', 'max:20'],
			'perusahaan' => ['nullable', 'string', 'max:150'],
		];
	}
}
