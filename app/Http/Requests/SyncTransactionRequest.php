<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class SyncTransactionRequest extends FormRequest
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

	/**
	 * informance also validated kode_group_perusahaan, kode_wilayah_perusahaan, kode_tingkat_jabatan,
	 * kode_organisasi, group_organisasi, kode_lokasi and locations against hr_master tables.
	 * Those tables/columns do not exist in hr_master_2026 and the sync endpoints never read those fields.
	 */
	public function rules(): array
	{
		return [
			'id' => 'present|array',
			'id_target' => 'nullable|array',
			'id_actual' => 'nullable|array',
			'id_actual_review' => 'nullable|array',
		];
	}

	protected function failedValidation(Validator $validator)
	{
		$message = $validator->errors()->first();
		$this->base->jsonFalse($message);
	}
}
