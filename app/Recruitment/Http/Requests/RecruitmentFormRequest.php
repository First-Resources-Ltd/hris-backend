<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Models\MstRecruitmentFormModel;
use App\Recruitment\Support\RecruitmentFormCatalog;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /recruitment-form-templates/{kode}/forms and PUT /recruitment-forms/{kode}: {nama, deskripsi?, jenis_form? (create only),
 * tahapan_diizinkan?, urutan?, aktif?, sections: [{judul, deskripsi?, berulang?, min_baris?, max_baris?, binding?, tampilan?, kolom?,
 * tampil_jika?, fields: [{kode_field, label, tipe, wajib?, binding?, sumber_opsi?, placeholder?, bantuan?, lebar?, max_panjang?,
 * min_nilai?, max_nilai?, file_tipe?, file_max_kb?, tampil_jika?, aktif?, options?: [{nilai, label}]}]}]}. sections replace the whole
 * content. sistem is not sent: it follows the binding (App\Recruitment\Support\RecruitmentFormCatalog).
 */
class RecruitmentFormRequest extends ApiRequest
{
	protected string $label = 'Form';

	/** The kind of the form: from the route on update, from the body on create. */
	public function jenis(): ?string
	{
		$form = $this->route('form');
		if ($form instanceof MstRecruitmentFormModel) return $form->jenis_form?->value;

		$jenis = $this->input('jenis_form');
		return $jenis === null || $jenis === '' ? null : (string) $jenis;
	}

	public function rules(): array
	{
		$condition = fn(string $prefix) => [
			"$prefix" => ['sometimes', 'nullable', 'array'],
			"$prefix.field" => ["required_with:$prefix", 'string', 'max:50'],
			"$prefix.operator" => ["required_with:$prefix", Rule::in(array_keys(RecruitmentFormCatalog::CONDITION_OPERATORS))],
			"$prefix.nilai" => ['nullable', 'string', 'max:150'],
		];

		return [
			'nama' => [$this->requiredOnCreate(), 'string', 'max:150'],
			'deskripsi' => ['sometimes', 'nullable', 'string', 'max:2000'],
			'jenis_form' => ['sometimes', 'nullable', Rule::enum(CandidateForm::class)],
			'tahapan_diizinkan' => ['sometimes', 'nullable', 'array'],
			'tahapan_diizinkan.*' => ['distinct', Rule::in(RecruitmentFormCatalog::all()['steps'])],
			'urutan' => ['sometimes', 'integer', 'min:1', 'max:999'],
			'aktif' => ['sometimes', 'boolean'],

			'sections' => [$this->requiredOnCreate(), 'array', 'min:1'],
			'sections.*.judul' => ['required', 'string', 'max:150'],
			'sections.*.deskripsi' => ['nullable', 'string', 'max:1000'],
			'sections.*.berulang' => ['sometimes', 'boolean'],
			'sections.*.min_baris' => ['nullable', 'integer', 'min:0', 'max:99'],
			'sections.*.max_baris' => ['nullable', 'integer', 'min:1', 'max:99'],
			'sections.*.binding' => ['nullable', Rule::in(array_keys(RecruitmentFormCatalog::GROUPS))],
			'sections.*.tampilan' => ['sometimes', Rule::in(['fields', 'table'])],
			'sections.*.kolom' => ['nullable', 'array'],
			'sections.*.kolom.*.kode' => ['required', 'string', 'max:30', 'regex:/^[a-z][a-z0-9_]*$/'],
			'sections.*.kolom.*.label' => ['required', 'string', 'max:50'],
			...$condition('sections.*.tampil_jika'),

			'sections.*.fields' => ['required', 'array', 'min:1'],
			'sections.*.fields.*.kode_field' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/'],
			'sections.*.fields.*.label' => ['required', 'string', 'max:150'],
			'sections.*.fields.*.tipe' => ['required', Rule::in(array_keys(RecruitmentFormCatalog::FIELD_TYPES))],
			'sections.*.fields.*.wajib' => ['sometimes', 'boolean'],
			'sections.*.fields.*.binding' => ['nullable', 'string', 'max:60'],
			'sections.*.fields.*.sumber_opsi' => ['nullable', Rule::in(array_keys(RecruitmentFormCatalog::OPTION_SOURCES))],
			'sections.*.fields.*.placeholder' => ['nullable', 'string', 'max:150'],
			'sections.*.fields.*.bantuan' => ['nullable', 'string', 'max:255'],
			'sections.*.fields.*.lebar' => ['sometimes', Rule::in(['full', 'half', 'third'])],
			'sections.*.fields.*.max_panjang' => ['nullable', 'integer', 'min:1', 'max:65535'],
			'sections.*.fields.*.min_nilai' => ['nullable', 'numeric'],
			'sections.*.fields.*.max_nilai' => ['nullable', 'numeric'],
			'sections.*.fields.*.file_tipe' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(,[a-z0-9]+)*$/'],
			'sections.*.fields.*.file_max_kb' => ['nullable', 'integer', 'min:1', 'max:20480'],
			...$condition('sections.*.fields.*.tampil_jika'),
			'sections.*.fields.*.aktif' => ['sometimes', 'boolean'],
			// C&B form lines (binding cnb_item.<key>)
			'sections.*.fields.*.kode_komponen_gaji' => ['nullable', 'string', 'max:10'],
			'sections.*.fields.*.cnb_isian' => ['nullable', Rule::in(array_keys(\App\Recruitment\Support\CnbFormDefinition::COLUMNS))],
			'sections.*.fields.*.cnb_berulang' => ['nullable', 'boolean'],
			'sections.*.fields.*.cnb_basis_default' => ['nullable', 'array'],
			'sections.*.fields.*.cnb_basis_default.*.current' => ['nullable', Rule::in(['nett', 'gross'])],
			'sections.*.fields.*.cnb_basis_default.*.expected' => ['nullable', Rule::in(['nett', 'gross'])],
			'sections.*.fields.*.options' => ['sometimes', 'array'],
			'sections.*.fields.*.options.*.nilai' => ['required', 'string', 'max:50'],
			'sections.*.fields.*.options.*.label' => ['required', 'string', 'max:150'],
		];
	}

	public function messages(): array
	{
		return [
			'sections.*.fields.*.kode_field.regex' => 'A field key uses lowercase letters, digits and _ and starts with a letter.',
			'sections.*.kolom.*.kode.regex' => 'A column key uses lowercase letters, digits and _ and starts with a letter.',
			'sections.*.fields.*.file_tipe.regex' => 'List the file extensions separated by commas, e.g. pdf,jpg,png.',
		];
	}

	public function withValidator(Validator $validator): void
	{
		$validator->after(function (Validator $validator) {
			if ($validator->errors()->isNotEmpty()) return;

			$jenis = $this->jenis();
			$allowed = RecruitmentFormCatalog::allowedSteps($jenis);
			if ($allowed !== null && $this->filled('tahapan_diizinkan') && array_diff($this->input('tahapan_diizinkan'), $allowed)) {
				$validator->errors()->add('tahapan_diizinkan', 'This kind of form can only be on: ' . implode(', ', $allowed) . '.');
			}
			if ($this->has('sections')) $this->checkContent($validator, $jenis);
		});
	}

	private function checkContent(Validator $validator, ?string $jenis): void
	{
		$targets = RecruitmentFormCatalog::bindings($jenis);
		$isCnb = $jenis === CandidateForm::CnbForm->value;
		$payrollCodes = $isCnb ? \App\Recruitment\Support\PayrollRates::componentNames(array_values(array_filter(array_merge(...array_map(
			fn($section) => array_column($section['fields'] ?? [], 'kode_komponen_gaji'),
			(array) $this->input('sections'),
		))))) : [];
		$keys = [];
		$bindings = [];
		$fields = [];

		foreach ($this->input('sections') as $s => $section) {
			$name = "sections.$s";
			$berulang = !empty($section['berulang']);
			$table = ($section['tampilan'] ?? 'fields') === 'table';
			$group = $section['binding'] ?? null;

			if ($group && !$berulang) $validator->errors()->add("$name.binding", 'Only a repeatable section can be bound to a group.');
			if ($berulang && isset($section['min_baris'], $section['max_baris']) && $section['min_baris'] > $section['max_baris']) {
				$validator->errors()->add("$name.max_baris", 'The maximum rows cannot be below the minimum.');
			}
			if ($table && $berulang) $validator->errors()->add("$name.tampilan", 'A table section cannot be repeatable.');
			if ($table && empty($section['kolom'])) $validator->errors()->add("$name.kolom", 'A table section needs at least one column.');

			foreach ($section['fields'] as $f => $field) {
				$path = "$name.fields.$f";
				$key = $field['kode_field'];
				if (isset($keys[$key])) $validator->errors()->add("$path.kode_field", "The field key \"$key\" is used twice in this form.");
				$keys[$key] = $path;
				$fields[$path] = $field;

				$binding = $field['binding'] ?? null;
				// a C&B form may add its own lines: cnb_item.<any key> (the template defines the lines)
				$cnbLine = $isCnb && is_string($binding) && preg_match('/^cnb_item\.[a-z][a-z0-9_]*$/', $binding);
				if ($cnbLine) {
					if (empty($field['cnb_isian'])) $validator->errors()->add("$path.cnb_isian", 'Choose how this C&B line is filled in.');
					$code = $field['kode_komponen_gaji'] ?? null;
					if ($code !== null && $code !== '' && !isset($payrollCodes[$code])) {
						$validator->errors()->add("$path.kode_komponen_gaji", "\"$code\" is not an active payroll salary component.");
					}
				}
				if ($binding !== null && $binding !== '') {
					$target = $targets[$binding] ?? ($cnbLine ? ['label' => $field['label'], 'group' => null] : null);
					if (!$target) {
						$validator->errors()->add("$path.binding", "\"$binding\" cannot be bound in this kind of form.");
					} elseif (($target['group'] ?? null) !== $group && !(($target['group'] ?? null) === null && !$berulang)) {
						$validator->errors()->add("$path.binding", ($target['group'] ?? null)
							? "\"$binding\" belongs in a repeatable section bound to {$target['group']}."
							: "\"$binding\" cannot be in a repeatable section.");
					}
					if (isset($bindings[$binding])) $validator->errors()->add("$path.binding", "\"$binding\" is bound twice in this form.");
					$bindings[$binding] = $field;
				}

				if (in_array($field['tipe'], RecruitmentFormCatalog::CHOICE_TYPES, true) && empty($field['sumber_opsi']) && empty($field['options'])) {
					$validator->errors()->add("$path.options", 'A choice field needs a source list or at least one option.');
				}
				if (isset($field['min_nilai'], $field['max_nilai']) && $field['min_nilai'] > $field['max_nilai']) {
					$validator->errors()->add("$path.max_nilai", 'The maximum cannot be below the minimum.');
				}
			}
		}

		foreach (RecruitmentFormCatalog::systemBindings($jenis) as $binding) {
			$field = $bindings[$binding] ?? null;
			if (!$field) {
				$validator->errors()->add('sections', "The system field \"{$targets[$binding]['label']}\" ($binding) is required in this kind of form.");
			} elseif (!($field['wajib'] ?? false) || !($field['aktif'] ?? true)) {
				$validator->errors()->add('sections', "The system field \"{$field['label']}\" must stay active and required.");
			}
		}

		// a condition reads another field of the same form
		$conditions = [];
		foreach ($this->input('sections') as $s => $section) {
			if (!empty($section['tampil_jika'])) $conditions["sections.$s.tampil_jika"] = [$section['tampil_jika'], null];
		}
		foreach ($fields as $path => $field) {
			if (!empty($field['tampil_jika'])) $conditions["$path.tampil_jika"] = [$field['tampil_jika'], $field['kode_field']];
		}
		foreach ($conditions as $path => [$condition, $self]) {
			$target = $condition['field'];
			if ($target === $self || !isset($keys[$target])) {
				$validator->errors()->add("$path.field", "The condition must point at another field of this form (\"$target\" is not one).");
			} elseif ($condition['operator'] !== 'filled' && ($condition['nilai'] ?? '') === '') {
				$validator->errors()->add("$path.nilai", 'Give the value the condition compares with.');
			}
		}
	}
}
