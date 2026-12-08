<?php

namespace App\Recruitment\Http\Requests;

/** POST /offering-proposals/{p}/signed/approve {signed_uploaded_at}: the signed copy HR looked at. */
class SignedReviewRequest extends ApiRequest
{
	protected string $label = 'Signed letter review';

	public function rules(): array
	{
		return [
			'signed_uploaded_at' => ['required', 'date_format:Y-m-d H:i:s'],
		];
	}
}
