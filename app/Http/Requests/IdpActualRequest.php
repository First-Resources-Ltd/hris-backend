<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use App\Models\TrnIDPTargetModel;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IdpActualRequest extends FormRequest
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
			'id' => 'nullable|string|max:50',
			'idp_target_id' => [
				'required',
				Rule::exists(TrnIDPTargetModel::class, 'id'),
			],
			'actual_date' => 'required|date|date_format:Y-m-d',
			'keterangan_actual' => 'present',
			'file_actual_base64' => 'required|array',
		];
	}

	public function messages(): array
	{
		return [
			'idp_target_id.exists' => __('request_messages.idp_target_not_found_90ea6b'),
		];
	}

	protected function failedValidation(Validator $validator)
	{
		$message = $validator->errors()->first();
		$this->base->jsonFalse($message);
	}
}
