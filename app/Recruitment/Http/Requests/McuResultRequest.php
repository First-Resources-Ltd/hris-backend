<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\McuResult;
use Illuminate\Validation\Rule;

/**
 * POST /mcus/{id}/result and PATCH /mcus/{id}/result (multipart) {hasil, catatan?, report?}: the clinic's result,
 * recorded or corrected. catatan is required with fit_with_note; the report is an optional PDF.
 */
class McuResultRequest extends ApiRequest
{
	protected string $label = 'MCU result';

	/** Upload limit in KB for the report (20 MB). */
	public const MAX_FILE_KB = 20480;

	public function rules(): array
	{
		return [
			'hasil' => ['required', Rule::in([McuResult::Fit->value, McuResult::FitWithNote->value, McuResult::Unfit->value])],
			'catatan' => ['nullable', 'string', 'required_if:hasil,' . McuResult::FitWithNote->value],
			'report' => ['sometimes', 'file', 'mimes:pdf', 'max:' . self::MAX_FILE_KB],
		];
	}

	public function messages(): array
	{
		return [
			'catatan.required_if' => 'A note is required when the result is fit with note.',
			'report.mimes' => 'The report must be a PDF file.',
			'report.max' => 'The report may not be larger than 20 MB.',
		];
	}
}
