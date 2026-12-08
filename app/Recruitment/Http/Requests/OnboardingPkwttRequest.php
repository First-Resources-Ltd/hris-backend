<?php

namespace App\Recruitment\Http\Requests;

/**
 * POST /onboardings/pkwtt {onboarding_ids?: [int]}: the onboardings to give the PKWTT letter; none = every posted one.
 * The cap (config recruitment.pkwtt_bulk_max) is checked by the controller, which answers 422.
 */
class OnboardingPkwttRequest extends ApiRequest
{
	protected string $label = 'PKWTT';

	public function rules(): array
	{
		return [
			'onboarding_ids' => ['sometimes', 'array'],
			'onboarding_ids.*' => ['integer', 'distinct'],
		];
	}
}
