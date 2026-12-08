<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/** POST /candidates/{kode}/withdraw: the candidate pulls out of the process. */
class WithdrawCandidateRequest extends ApiRequest
{
	protected string $label = 'Withdraw candidate';

	public function rules(): array
	{
		return [
			'kode_alasan' => ['required', 'string', Rule::exists('talent_recruitment.mst_alasan', 'kode')->where('aktif', 1)],
			'catatan' => ['nullable', 'string', 'max:2000'],
		];
	}

	public function after(): array
	{
		return [$this->reasonNoteRule()];
	}
}
