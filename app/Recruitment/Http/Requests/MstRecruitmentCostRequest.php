<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\RecruitmentCostType;
use App\Recruitment\Enums\RecruitmentStep;
use Illuminate\Validation\Rule;

/** /recruitment-cost: the code is generated, so it is never sent. nama is unique among the items. */
class MstRecruitmentCostRequest extends ApiRequest
{
	protected string $label = 'Recruitment cost';

	public function rules(): array
	{
		$required = $this->requiredOnCreate();

		return [
			'nama' => [$required, 'string', 'max:150',
				Rule::unique('talent_recruitment.mst_recruitment_cost', 'nama')->ignore($this->route('recruitmentCost')?->kode, 'kode')],
			'tipe' => [$required, Rule::enum(RecruitmentCostType::class)],
			'is_wajib' => ['sometimes', 'boolean'],
			'input_proses' => [$required, Rule::in(array_map(fn(RecruitmentStep $step) => $step->value, RecruitmentStep::templateSteps()))],
			'aktif' => ['sometimes', 'boolean'],
		];
	}
}
