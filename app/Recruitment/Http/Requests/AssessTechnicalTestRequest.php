<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\TechnicalTestStatus;
use Illuminate\Validation\Rule;

/**
 * POST /technical-tests/{id}/assess {skor, hasil, catatan?}: the assessor's verdict. Pass or fail is the assessor's
 * choice, not derived from the score. skor may be left out only when failing a test that was never submitted.
 */
class AssessTechnicalTestRequest extends ApiRequest
{
	protected string $label = 'Technical test assessment';

	public function rules(): array
	{
		$neverSubmitted = $this->route('technicalTest')?->status === TechnicalTestStatus::Assigned;

		return [
			'skor' => [$neverSubmitted ? 'nullable' : 'required', 'integer', 'between:0,100'],
			'hasil' => ['required', Rule::in([TechnicalTestStatus::Passed->value, TechnicalTestStatus::Failed->value])],
			'catatan' => ['nullable', 'string'],
		];
	}
}
