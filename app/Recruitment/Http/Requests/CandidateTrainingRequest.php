<?php

namespace App\Recruitment\Http\Requests;

/** /candidates/{kode}/trainings */
class CandidateTrainingRequest extends ApiRequest
{
	protected string $label = 'Candidate training';

	public function rules(): array
	{
		return [
			'subjek' => [$this->requiredOnCreate(), 'string', 'max:150'],
			'penyelenggara' => ['nullable', 'string', 'max:150'],
			'durasi' => ['nullable', 'string', 'max:50'],
			'periode' => ['nullable', 'string', 'max:50'],
		];
	}
}
