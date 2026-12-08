<?php

namespace App\Http\Requests;

/**
 * Same error format as SyncPhotoRequest ("Validation Error." + data), but employeePhoto sends NIKs in `nik`.
 */
class SyncEmployeePhotoRequest extends SyncPhotoRequest
{
	public function rules(): array
	{
		return [
			'nik' => 'present|array',
		];
	}
}
