<?php

namespace App\Recruitment\Http\Requests;

/**
 * POST .../documents/{item}/approve {uploaded_at} and .../reject {alasan, uploaded_at}. uploaded_at is the upload HR
 * looked at, so a file the candidate replaced in the meantime is never approved unseen.
 */
class DocumentReviewRequest extends ApiRequest
{
	protected string $label = 'Document review';

	public function rules(): array
	{
		$rejecting = $this->route()?->getActionMethod() === 'reject';

		return [
			'uploaded_at' => ['required', 'date_format:Y-m-d H:i:s'],
			'alasan' => [$rejecting ? 'required' : 'prohibited', 'string'],
		];
	}
}
