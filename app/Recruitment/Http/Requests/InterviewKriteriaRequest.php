<?php

namespace App\Recruitment\Http\Requests;

/** /interview-kriteria */
class InterviewKriteriaRequest extends ApiRequest
{
	protected string $label = 'Interview kriteria';

	public function rules(): array
	{
		return [
			'header' => [$this->requiredOnCreate(), 'string', 'max:100'],
			'subheader' => ['nullable', 'string', 'max:100'],
			'deskripsi' => ['nullable', 'string', 'max:5000'],
			'aktif' => ['sometimes', 'boolean'],
		];
	}
}
