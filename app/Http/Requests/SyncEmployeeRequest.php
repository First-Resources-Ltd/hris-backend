<?php

namespace App\Http\Requests;

/**
 * informance's employees_new had no validation; niks is optional so requests accepted there stay accepted.
 */
class SyncEmployeeRequest extends SyncTransactionRequest
{
	public function rules(): array
	{
		return [
			'niks' => 'nullable|array',
		];
	}
}
