<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class DashboardPersonalRequest extends FormRequest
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
	 * tahun and bulan go together; without both the latest rated month is returned.
	 */
	public function rules(): array
	{
		return [
			'nik' => ['required', 'string', 'exists:mst_biodata,nik'],
			'tahun' => ['nullable', 'integer', 'digits:4', 'required_with:bulan'],
			'bulan' => ['nullable', 'integer', 'between:1,12', 'required_with:tahun'],
		];
	}

	protected function failedValidation(Validator $validator)
	{
		$res['message'] = $validator->errors()->first();
		$this->base->jsonFalse($res);
	}
}
