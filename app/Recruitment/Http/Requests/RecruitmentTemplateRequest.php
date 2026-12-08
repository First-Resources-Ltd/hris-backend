<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Models\MstRecruitmentFormModel;
use App\Recruitment\Models\MstRecruitmentTemplateModel;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * /recruitment-templates {nama, aktif?, is_default?, kode_form_template, recruiters?: [nik], steps: [{tahapan, urutan, forms?:
 * [kode_form]}]}. steps and recruiters replace the whole list (a recruiter on another template moves to this one). The same
 * urutan = a parallel stage (numbers are compacted to 1..n). Onboarding is required and is the last stage, alone; at least one
 * stage comes before it. The forms come from the form template the recruitment template picked, each on one step at most and only
 * on a step the form allows (e.g. the C&B form on offering); a form newly put on a step must be active. Changing the form template
 * needs the steps too.
 */
class RecruitmentTemplateRequest extends ApiRequest
{
	protected string $label = 'Recruitment template';

	public function rules(): array
	{
		return [
			'nama' => [$this->requiredOnCreate(), 'string', 'max:150'],
			'aktif' => ['sometimes', 'boolean'],
			'is_default' => ['sometimes', 'boolean'],
			'kode_form_template' => [$this->requiredOnCreate(), 'string', Rule::exists('talent_recruitment.mst_recruitment_form_template', 'kode')->where('aktif', 1)],
			'recruiters' => ['sometimes', 'array'],
			'recruiters.*' => ['string', 'distinct', Rule::exists('hr_master_2026.mst_biodata', 'nik')],
			'steps' => [$this->requiredOnCreate(), 'array', 'min:2'],
			'steps.*.tahapan' => ['required', 'distinct', Rule::in(array_map(fn(RecruitmentStep $step) => $step->value, RecruitmentStep::templateSteps()))],
			'steps.*.urutan' => ['required', 'integer', 'min:1', 'max:99'],
			'steps.*.forms' => ['sometimes', 'array'],
			'steps.*.forms.*' => ['string', 'distinct'],
		];
	}

	public function messages(): array
	{
		return [
			'steps.*.forms.*.distinct' => 'A form can be on one step only.',
			'steps.*.tahapan.distinct' => 'A step can be in the template only once.',
			'recruiters.*.distinct' => 'A recruiter can be listed once.',
			'recruiters.*.exists' => 'Recruiter :input is not an employee.',
			'kode_form_template.exists' => 'Pick an active form template.',
		];
	}

	public function withValidator(Validator $validator): void
	{
		$validator->after(function (Validator $validator) {
			if ($validator->errors()->isNotEmpty()) return;

			$template = $this->route('template');
			$template = $template instanceof MstRecruitmentTemplateModel ? $template : null;
			$formTemplate = $this->input('kode_form_template', $template?->kode_form_template);
			if (!$this->has('steps')) {
				if ($template && $this->has('kode_form_template') && $formTemplate !== $template->kode_form_template) {
					$validator->errors()->add('steps', 'Send the steps with their forms when the form template changes.');
				}
				return;
			}

			$steps = collect($this->input('steps'));
			$onboarding = $steps->firstWhere('tahapan', RecruitmentStep::Onboarding->value);
			if (!$onboarding) {
				$validator->errors()->add('steps', 'The onboarding step is required.');
				return;
			}
			$others = $steps->where('tahapan', '!=', RecruitmentStep::Onboarding->value);
			if ($others->contains(fn($step) => (int) $step['urutan'] >= (int) $onboarding['urutan'])) {
				$validator->errors()->add('steps', 'Onboarding must be the last stage, alone: every other step needs a lower urutan.');
			}
			$this->checkForms($validator, $steps, $formTemplate, $template);
		});
	}

	private function checkForms(Validator $validator, $steps, ?string $formTemplate, ?MstRecruitmentTemplateModel $template): void
	{
		$picked = $steps->pluck('forms')->flatten()->filter()->values();
		if ($picked->isEmpty()) return;

		$forms = MstRecruitmentFormModel::whereIn('kode', $picked->all())->get()->keyBy('kode');
		$kept = $template ? $template->forms()->pluck('kode_form')->all() : [];
		foreach ($steps as $step) {
			foreach ($step['forms'] ?? [] as $kode) {
				$form = $forms[$kode] ?? null;
				if (!$form || $form->kode_form_template !== $formTemplate) {
					$validator->errors()->add('steps', "Form $kode is not in the picked form template.");
				} elseif (!$form->aktif && !in_array($kode, $kept, true)) {
					$validator->errors()->add('steps', "The form \"{$form->nama}\" is inactive.");
				} elseif (!$form->allowedOn($step['tahapan'])) {
					$validator->errors()->add('steps', "The form \"{$form->nama}\" can only be on: " . implode(', ', $form->tahapan_diizinkan) . '.');
				}
			}
		}
	}
}
