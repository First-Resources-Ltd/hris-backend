<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Models\MstInterviewKriteriaModel;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * /interview-template: the criteria (ordered, each with an optional weight), the scale and the scoring rules, and the PTKs and
 * recruiters it is assigned to (a PTK or recruiter on another template moves here). kriteria items are {id, bobot?} or a bare
 * id; copy_from copies another template's criteria and rules on create.
 */
class InterviewTemplateRequest extends ApiRequest
{
	protected string $label = 'Interview template';

	public function rules(): array
	{
		return [
			'nama' => [$this->isCreate() ? 'required' : 'sometimes', 'string', 'max:150'],
			'is_default' => ['sometimes', 'boolean'],
			'skor_min' => ['sometimes', 'integer', 'between:0,20'],
			'skor_max' => ['sometimes', 'integer', 'between:1,20'],
			'panduan_skor' => ['sometimes', 'nullable', 'array'],
			'panduan_skor.*.skor' => ['required', 'integer', 'distinct'],
			'panduan_skor.*.label' => ['required', 'string', 'max:50'],
			'panduan_skor.*.deskripsi' => ['nullable', 'string', 'max:1000'],
			'batas_lanjut' => ['sometimes', 'nullable', 'numeric'],
			'batas_pertimbangkan' => ['sometimes', 'nullable', 'numeric'],
			'min_karakter_catatan' => ['sometimes', 'integer', 'between:0,1000'],
			'kriteria' => ['sometimes', 'array'],
			'kriteria.*' => [function (string $attribute, $value, \Closure $fail) {
				$id = is_array($value) ? ($value['id'] ?? null) : $value;
				$bobot = is_array($value) ? ($value['bobot'] ?? null) : null;
				if (!is_numeric($id)) return $fail('Each criterion needs an id.');
				if ($bobot !== null && (!is_numeric($bobot) || $bobot < 0)) return $fail('A criterion weight must be a number of 0 or more.');
				$kriteria = MstInterviewKriteriaModel::find($id);
				// a criterion deactivated after it was put in this template may stay in it
				$inTemplate = !$this->isCreate()
					&& $this->route('template')?->kriteria()->where('id_kriteria', $id)->exists();
				if (!$kriteria || (!$kriteria->aktif && !$inTemplate)) $fail('Each criterion must exist and be active.');
			}],
			'ptk' => ['sometimes', 'array'],
			'ptk.*' => ['string', 'distinct', Rule::exists('talent_recruitment.trn_talent_request', 'kode')],
			'recruiters' => ['sometimes', 'array'],
			'recruiters.*' => ['string', 'distinct', Rule::exists('hr_master_2026.mst_biodata', 'nik')],
			'copy_from' => $this->isCreate()
				? ['nullable', 'integer', Rule::exists('talent_recruitment.mst_interview_template', 'id')]
				: ['prohibited'],
		];
	}

	/**
	 * The scale runs low to high, the guide's scores sit on it, and the thresholds (when set) sit on it too with lanjut above
	 * pertimbangkan. Values not sent are read from the stored template.
	 */
	public function withValidator(Validator $validator): void
	{
		$validator->after(function (Validator $validator) {
			if ($validator->errors()->isNotEmpty()) return;
			$stored = $this->isCreate() ? null : $this->route('template');
			$value = fn(string $key, $default = null) => $this->has($key) ? $this->input($key) : ($stored?->$key ?? $default);
			$min = (int) $value('skor_min', 1);
			$max = (int) $value('skor_max', 4);
			if ($min >= $max) {
				$validator->errors()->add('skor_max', 'The highest score must be above the lowest score.');
				return;
			}
			foreach ((array) $value('panduan_skor', []) as $i => $row) {
				if ($row['skor'] < $min || $row['skor'] > $max) $validator->errors()->add("panduan_skor.$i.skor", "Each guide score must be between $min and $max.");
			}
			$lanjut = $value('batas_lanjut');
			$pertimbangkan = $value('batas_pertimbangkan');
			foreach (['batas_lanjut' => $lanjut, 'batas_pertimbangkan' => $pertimbangkan] as $key => $limit) {
				if ($limit !== null && ($limit < $min || $limit > $max)) $validator->errors()->add($key, "The threshold must be between $min and $max.");
			}
			if ($lanjut !== null && $pertimbangkan !== null && $lanjut <= $pertimbangkan) {
				$validator->errors()->add('batas_lanjut', 'The threshold for lanjut must be above the one for pertimbangkan.');
			}
		});
	}
}
