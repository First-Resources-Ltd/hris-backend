<?php

namespace App\Http\Requests;

class SyncKnowledgeRequest extends SyncTransactionRequest
{
	public function rules(): array
	{
		return [
			'id' => 'present|array',
		];
	}

	/**
	 * informance answered a missing / null id with "Id Field is not present".
	 */
	public function messages(): array
	{
		return [
			'id.present' => __('request_messages.id_field_is_not_present_b649a0'),
			'id.array' => __('request_messages.id_field_is_not_present_b649a0'),
		];
	}
}
