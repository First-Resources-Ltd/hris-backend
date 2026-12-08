<?php

namespace App\Recruitment\Http\Requests;

/** POST /portal/technical-tests/{id}/answer (multipart): the candidate's answer, a .zip only. */
class TechnicalTestAnswerRequest extends ApiRequest
{
	protected string $label = 'Technical test answer';

	public function rules(): array
	{
		return [
			'jawaban' => ['required', 'file', 'mimes:zip', 'max:' . TechnicalTestRequest::MAX_FILE_KB],
		];
	}

	public function messages(): array
	{
		return [
			'jawaban.mimes' => 'The answer must be a ZIP file.',
			'jawaban.max' => 'The answer may not be larger than 20 MB.',
		];
	}
}
