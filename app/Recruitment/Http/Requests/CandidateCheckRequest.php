<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Models\TrnTalentPoolModel;

/** POST /applied-candidates/check: the KTP number and the birth date are both required; the email is optional. */
class CandidateCheckRequest extends ApiRequest
{
	protected string $label = 'Candidate check';

	public function rules(): array
	{
		return [
			'no_identitas' => ['required', 'string', 'max:30'],
			'tanggal_lahir' => ['required', 'date_format:Y-m-d', 'before:today'],
			'email' => ['nullable', 'email', 'max:100'],
		];
	}

	/** A KTP number with no letter or digit in it ("---") says nothing. */
	public function withValidator($validator): void
	{
		$validator->after(function ($validator) {
			if (is_string($this->input('no_identitas')) && TrnTalentPoolModel::normaliseIdentity($this->input('no_identitas')) === null) {
				$validator->errors()->add('no_identitas', 'The KTP number must contain letters or digits.');
			}
		});
	}
}
