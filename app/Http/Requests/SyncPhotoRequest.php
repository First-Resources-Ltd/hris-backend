<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class SyncPhotoRequest extends FormRequest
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
			'id' => 'present|array',
		];
	}

	protected function failedValidation(Validator $validator)
	{
		$res['message'] = __('domain.validation_error_27af22');
		$res['data'] = $validator->errors();
		$this->base->jsonFalse($res);
	}
}
