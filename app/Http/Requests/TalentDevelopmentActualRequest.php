<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use App\Models\TrnTalentDevelopmentTargetModel;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TalentDevelopmentActualRequest extends FormRequest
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
			'talent_development_target_id' => [
				'required',
				Rule::exists(TrnTalentDevelopmentTargetModel::class, 'id'),
			],
			'actual_date' => 'required|date|date_format:Y-m-d',
			'deskripsi' => 'present',
			'file_actual_base64' => 'present|array',
		];
	}

	public function messages(): array
	{
		return [
			'talent_development_target_id.required' => __('request_messages.talent_development_target_id_is_required_fe4627'),
			'talent_development_target_id.exists' => __('request_messages.talent_development_target_not_found_212d74'),
			'actual_date.required' => __('request_messages.actual_date_is_required_2d5bae'),
		];
	}

	protected function failedValidation(Validator $validator)
	{
		$res['message'] = __('domain.failed_to_save_talent_development_actual_value_96f15d', ['arg1' => ($validator->errors()->first())]);
		$this->base->jsonFalse($res);
	}
}
