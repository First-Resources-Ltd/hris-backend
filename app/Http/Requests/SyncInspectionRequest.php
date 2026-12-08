<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Same rules and error format as informance's SyncController::validateTransSync($request, 'Inspection').
 * The kode_* fields are still required to keep the request contract, although inspections no longer read them.
 */
class SyncInspectionRequest extends FormRequest
{
	protected $base;

	public function __construct()
	{
		$this->base = new BaseController();
	}

	public function authorize(): bool
	{
		return true;
	}

	public function rules(): array
	{
		return [
			'kode_group_perusahaan' => 'required',
			'kode_wilayah_perusahaan' => 'required',
			'kode_tingkat_jabatan' => 'required',
			'group_organisasi' => 'required',
			'kode_organisasi' => 'required',
			'kode_lokasi' => 'required',
			'locations' => 'present|array',
			'id' => 'present|array',
		];
	}

	protected function failedValidation(Validator $validator)
	{
		$res['message'] = __('domain.validation_sync_inspection_failed_please_check_required_field_07f6c4');
		$res['data'] = $validator->errors()->getMessages();
		$this->base->jsonFalse($res);
	}
}
