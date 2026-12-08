<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use App\Models\TrnTalentDevelopmentModel;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PenilaianRequest extends FormRequest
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
	 * informance also read creator_nik, creator_name and creator_position from the body;
	 * those are now taken from the bearer token, so they are not validated (and ignored if sent).
	 */
	public function rules(): array
	{
		return [
			'talent_development_id' => [
				'required',
				Rule::exists(TrnTalentDevelopmentModel::class, 'id'),
			],
			'nilai' => 'required|integer',
			'deskripsi' => 'present',
			'actual_date' => 'required|date|date_format:Y-m-d',
		];
	}

	public function messages(): array
	{
		return [
			'talent_development_id.exists' => __('request_messages.talent_development_not_found_with_id_value_d9f760', ['arg1' => ($this->route('talent_development_id'))]),
			'nilai.required' => __('request_messages.score_nilai_is_required_b41344'),
		];
	}

	protected function prepareForValidation()
	{
		$this->merge(['talent_development_id' => $this->route('talent_development_id')]);
	}

	protected function failedValidation(Validator $validator)
	{
		$res['message'] = __('domain.failed_to_save_score_value_cad0d5', ['arg1' => ($validator->errors()->first())]);
		$this->base->jsonFalse($res);
	}
}
