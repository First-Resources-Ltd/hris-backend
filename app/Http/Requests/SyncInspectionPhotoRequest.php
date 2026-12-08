<?php

namespace App\Http\Requests;

/**
 * Same error format as SyncPhotoRequest ("Validation Error." + data), but inspectionPhoto sends IDs in `inspection_id_01`.
 */
class SyncInspectionPhotoRequest extends SyncPhotoRequest
{
	public function rules(): array
	{
		return [
			'inspection_id_01' => 'present|array',
		];
	}
}
