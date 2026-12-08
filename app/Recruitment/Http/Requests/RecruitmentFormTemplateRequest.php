<?php

namespace App\Recruitment\Http\Requests;

/** /recruitment-form-templates {nama, deskripsi?, aktif?, is_default?}. The forms are saved one by one (/recruitment-forms). */
class RecruitmentFormTemplateRequest extends ApiRequest
{
	protected string $label = 'Form template';

	public function rules(): array
	{
		return [
			'nama' => [$this->requiredOnCreate(), 'string', 'max:150'],
			'deskripsi' => ['sometimes', 'nullable', 'string', 'max:1000'],
			'aktif' => ['sometimes', 'boolean'],
			'is_default' => ['sometimes', 'boolean'],
		];
	}
}
