<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * POST /candidates/{kode}/technical-tests (multipart): assign a test.
 * PATCH /technical-tests/{id} (multipart): edit an open test; a later deadline reopens uploads, a new brief replaces the old.
 */
class TechnicalTestRequest extends ApiRequest
{
	protected string $label = 'Technical test';

	/** Upload limit in KB for the brief and the answer (20 MB). */
	public const MAX_FILE_KB = 20480;

	public function rules(): array
	{
		$required = $this->requiredOnCreate();

		return [
			'deskripsi' => [$required, 'string'],
			'deadline' => [$required, 'date_format:Y-m-d H:i:s', 'after:now'],
			'nik_assessor' => [$required, 'string', 'max:10', Rule::exists('hr_master_2026.mst_biodata', 'nik')],
			'brief' => ['sometimes', 'file', 'mimes:pdf,zip', 'max:' . self::MAX_FILE_KB],
		];
	}

	public function messages(): array
	{
		return [
			'deadline.after' => 'The deadline must be in the future.',
			'brief.mimes' => 'The brief must be a PDF or ZIP file.',
			'brief.max' => 'The brief may not be larger than 20 MB.',
		];
	}
}
