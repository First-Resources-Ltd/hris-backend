<?php

namespace App\Recruitment\Http\Requests;

/** PATCH /talent-requests/{kode}/flags: at least one of the PTK form's two yes/no flags. */
class TalentRequestFlagsRequest extends ApiRequest
{
	protected string $label = 'PTK flags';

	public function rules(): array
	{
		return [
			'is_diiklankan' => ['required_without:is_rahasia', 'boolean'],
			'is_rahasia' => ['required_without:is_diiklankan', 'boolean'],
		];
	}
}
