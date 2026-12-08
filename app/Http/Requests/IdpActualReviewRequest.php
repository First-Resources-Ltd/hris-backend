<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use App\Models\TrnIDPActualModel;
use App\Models\TrnIDPActualReviewModel;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IdpActualReviewRequest extends FormRequest
{
	protected $base;
	protected $review;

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
		$this->review = $this->base->getEnum((new TrnIDPActualReviewModel())->getTable(), 'review');

		return [
			'idp_actual_id' => [
				'required',
				Rule::exists(TrnIDPActualModel::class, 'id'),
			],
			'people_comment' => 'required|string',
			'review' => [
				'required',
				Rule::in($this->review),
			],
		];
	}

	public function messages(): array
	{
		$review_str = $this->base->generateStringInSql($this->review ?? []);

		return [
			'idp_actual_id.exists' => __('request_messages.idp_actual_not_found_c268a9'),
			'review.in' => __('request_messages.review_required_and_only_allowed_value_557c94', ['arg1' => ($review_str)]),
		];
	}

	protected function failedValidation(Validator $validator)
	{
		$message = $validator->errors()->first();
		$this->base->jsonFalse($message);
	}
}
