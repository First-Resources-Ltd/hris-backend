<?php

namespace App\Recruitment\Http\Requests;

use Illuminate\Validation\Rule;

/** PUT /talent-requests/{kode}/template: an active recruitment template, or null to go back to the recruiter's / default. */
class TalentRequestTemplateRequest extends ApiRequest
{
	protected string $label = 'PTK template';

	public function rules(): array
	{
		return [
			'kode_recruitment_template' => ['present', 'nullable', 'string', Rule::exists('talent_recruitment.mst_recruitment_template', 'kode')->where('aktif', 1)],
		];
	}
}
