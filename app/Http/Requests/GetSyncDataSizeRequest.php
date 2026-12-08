<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class GetSyncDataSizeRequest extends FormRequest
{
	public function authorize(): bool
	{
		return true;
	}

	public function rules(): array
	{
		return [
			'id_employee' => 'present|array',
			'id_education' => 'present|array',
			'id_job_history' => 'present|array',
			'id_experience' => 'present|array',
			'id_pdr' => 'present|array',
			'id_assessment' => 'present|array',
			'id_notes' => 'present|array',
			'id_knowledge' => 'present|array',
			'id_idp' => 'present|array',
			'id_idp_target' => 'nullable|array',
			'id_idp_actual' => 'nullable|array',
			'id_idp_actual_review' => 'nullable|array',
			'id_idp_actual_image' => 'nullable|array',
			'id_talent_development' => 'array',
			'id_talent_development_target' => 'nullable|array',
			'id_talent_development_actual' => 'nullable|array',
			'id_talent_development_actual_review' => 'nullable|array',
			'id_pa_point' => 'nullable|array',
			'id_penilaian' => 'nullable|array',
		];
	}

	protected function failedValidation(Validator $validator)
	{
		$res['success'] = false;
		$res['message'] = __('domain.validation_sync_size_data_failed_please_check_required_field_6ab5d8');
		$res['data'] = $validator->errors()->getMessages();

		if (isset($res['data']['locations'])) {
			$res['data']['locations'] = [__('request_messages.the_field_locations_is_required_and_must_be_array_data_of_locations_29e042')];
		}

		throw new HttpResponseException(response()->json($res, 400));
	}
}
