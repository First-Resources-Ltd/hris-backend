<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use App\Models\TrnTalentDevelopmentActualModel;
use App\Models\TrnTalentDevelopmentActualReviewModel;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TalentDevelopmentActualReviewRequest extends FormRequest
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
		$review = $this->base->getEnum((new TrnTalentDevelopmentActualReviewModel())->getTable(), 'review');

		return [
			'talent_development_actual_id' => [
				'required',
				Rule::exists(TrnTalentDevelopmentActualModel::class, 'id'),
			],
			'people_comment' => 'required',
			'review' => [
				'required',
				Rule::in($review),
			],
		];
	}

	public function messages(): array
	{
		return [
			'talent_development_actual_id.required' => __('request_messages.talent_development_actual_id_is_required_afd4a0'),
			'talent_development_actual_id.exists' => __('request_messages.talent_development_actual_not_found_24ff28'),
			'people_comment.required' => __('request_messages.people_comment_is_required_9efb75'),
			'review.required' => __('request_messages.review_is_required_57b287'),
		];
	}

	protected function failedValidation(Validator $validator)
	{
		$res['message'] = __('domain.failed_to_save_talent_development_actual_review_value_cf6ab7', ['arg1' => ($validator->errors()->first())]);
		$this->base->jsonFalse($res);
	}
}
