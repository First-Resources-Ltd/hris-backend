<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Support\OfferingRoles;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** PUT /talent-requests/{kode}/recruiter: the recruiter is an employee who has not resigned. */
class TalentRequestRecruiterRequest extends ApiRequest
{
	protected string $label = 'Recruiter';

	public function rules(): array
	{
		$today = now(resolve('app_timezone'))->toDateString();

		return [
			'nik_recruiter' => ['required', 'string', 'max:10',
				Rule::exists('hr_master_2026.mst_biodata', 'nik')->where(fn($q) => $q->whereNull('tanggal_resign')->orWhere('tanggal_resign', '>', $today))],
		];
	}

	public function messages(): array
	{
		return ['nik_recruiter.exists' => 'The recruiter must be an employee who has not resigned.'];
	}

	/** Beyond the format: the NIK must currently hold a slot of the recruitment tree in the organisation structure. */
	public function withValidator(Validator $validator): void
	{
		$validator->after(function ($validator) {
			if ($validator->errors()->has('nik_recruiter')) return;
			if (!OfferingRoles::isRecruiter((string) $this->input('nik_recruiter'))) {
				$validator->errors()->add('nik_recruiter', 'The recruiter must currently hold a position in the recruitment team of the organisation structure.');
			}
		});
	}
}
