<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * POST /candidates/{kode}/forms/{jenis_form}/review {keputusan: confirmed|rejected, submitted_at, catatan?}: HR's decision on a
 * submitted form. submitted_at is the submission HR looked at (the stale-review guard); a rejection needs catatan.
 */
class FormReviewRequest extends ApiRequest
{
	protected string $label = 'Form review';

	public function rules(): array
	{
		return [
			'keputusan' => ['required', Rule::in(['confirmed', 'rejected'])],
			'submitted_at' => ['required', 'date_format:Y-m-d H:i:s'],
			'catatan' => ['required_if:keputusan,rejected', 'nullable', 'string', 'max:2000'],
		];
	}
}
