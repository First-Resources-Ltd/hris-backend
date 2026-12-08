<?php

namespace App\Http\Requests;

class SyncTalentDevelopmentRequest extends SyncTransactionRequest
{
	public function rules(): array
	{
		return array_merge(parent::rules(), [
			'id_penilaian' => 'nullable|array',
		]);
	}
}
