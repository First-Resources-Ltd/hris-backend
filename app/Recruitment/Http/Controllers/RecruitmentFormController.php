<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\RecruitmentFormRequest;
use App\Recruitment\Models\MstRecruitmentFormModel;
use App\Recruitment\Models\MstRecruitmentFormTemplateModel;
use App\Recruitment\Models\MstRecruitmentTemplateStepFormModel;
use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Support\CnbFormDefinition;
use App\Recruitment\Support\PayrollRates;
use App\Recruitment\Support\RecruitmentFormCatalog;
use Illuminate\Support\Facades\DB;

/**
 * The candidate forms of a form template (mst_recruitment_form) and their content: sections, fields, options. The content is saved
 * whole and only while the form template is not frozen (no candidate answered it yet); name, description and active still change
 * after that. A field's sistem flag follows its binding (App\Recruitment\Support\RecruitmentFormCatalog::systemBindings).
 */
class RecruitmentFormController extends BaseController
{
	private const FROZEN = 'A candidate already uses this form template, so its forms can no longer change. Duplicate the form template and use the copy instead.';

	/**
	 * GET /recruitment-forms/{kode} — the whole definition. digunakan = its content cannot change now: for a C&B form, while candidates
	 * lock it (dikunci_oleh: in offering or with the form sent); for other forms, once a candidate uses the form template.
	 */
	public function show(MstRecruitmentFormModel $form)
	{
		if ($form->jenis_form === CandidateForm::CnbForm) {
			$locked = CnbFormDefinition::lockedBy($form->kode);

			return $this->jsonTrue(['data' => [...$form->definition(), 'digunakan' => $locked !== [], 'dikunci_oleh' => $locked]]);
		}

		return $this->jsonTrue(['data' => [...$form->definition(), 'digunakan' => $form->template->isUsed()]]);
	}

	/** POST /recruitment-form-templates/{kode}/forms — a new form with its content; one form per kind (jenis_form) in a set. */
	public function store(RecruitmentFormRequest $request, MstRecruitmentFormTemplateModel $formTemplate)
	{
		if ($formTemplate->isUsed()) return $this->jsonFalse(self::FROZEN, 409);
		$data = $request->validated();
		$jenis = $request->jenis();
		if ($jenis && $formTemplate->forms()->where('jenis_form', $jenis)->exists()) {
			return $this->jsonFalse('This form template already has a ' . RecruitmentFormCatalog::kindLabel($jenis) . '.', 409);
		}

		$nik = $this->nik($request);
		$form = DB::transaction(function () use ($formTemplate, $data, $jenis, $nik) {
			$form = MstRecruitmentFormModel::createWithKode([
				'kode_form_template' => $formTemplate->kode,
				'nama' => $data['nama'],
				'deskripsi' => $data['deskripsi'] ?? null,
				'jenis_form' => $jenis,
				'diisi_di' => RecruitmentFormCatalog::filledIn($jenis),
				'tahapan_diizinkan' => $this->steps($data, $jenis),
				'urutan' => $data['urutan'] ?? ((int) $formTemplate->forms()->max('urutan') + 1),
				'aktif' => $data['aktif'] ?? true,
				'created_by' => $nik, 'updated_by' => $nik,
			]);
			$form->syncSections($this->withSystemFlags($data['sections'], $jenis), $nik);

			return $form;
		});

		return $this->jsonTrue(['data' => $form->refresh()->definition(), 'message' => 'Form created successfully.']);
	}

	/**
	 * PUT/PATCH /recruitment-forms/{kode} — nama, deskripsi and aktif always; tahapan_diizinkan, urutan and sections only while the
	 * form template is not frozen (409).
	 */
	public function update(RecruitmentFormRequest $request, MstRecruitmentFormModel $form)
	{
		$data = $request->validated();
		$structural = array_intersect_key($data, array_flip(['tahapan_diizinkan', 'urutan', 'sections']));
		$jenis = $form->jenis_form?->value;
		$isCnb = $jenis === CandidateForm::CnbForm->value;
		if ($structural && $isCnb) {
			// the C&B form changes in its template, except while a candidate using it is in offering or has sent the form
			if ($locked = CnbFormDefinition::lockedBy($form->kode)) {
				return $this->jsonFalse([
					'message' => 'The C&B form cannot change while these candidates are in offering or have sent it: ' . implode(', ', $locked) . '.',
					'data' => ['reason' => 'cnb_locked', 'candidates' => $locked],
				], 409);
			}
		} elseif ($structural && $form->template->isUsed()) {
			// deactivating is always allowed: recruitment templates that picked the form keep it, new picks cannot
			return $this->jsonFalse(self::FROZEN, 409);
		}

		$nik = $this->nik($request);
		DB::transaction(function () use ($form, $data, $jenis, $nik) {
			$form->update([
				...array_intersect_key($data, array_flip(['nama', 'deskripsi', 'urutan', 'aktif'])),
				...(array_key_exists('tahapan_diizinkan', $data) ? ['tahapan_diizinkan' => $this->steps($data, $jenis)] : []),
				'updated_by' => $nik,
			]);
			if (array_key_exists('sections', $data)) {
				$form->syncSections($this->withSystemFlags($data['sections'], $jenis), $nik);
				if ($isCnb) CnbFormDefinition::syncItems($form->kode);
			}
		});

		return $this->jsonTrue(['data' => $form->refresh()->definition(), 'message' => 'Form updated successfully.']);
	}

	/** DELETE /recruitment-forms/{kode} — only while the form template is not frozen and no recruitment template step uses it (409). */
	public function destroy(MstRecruitmentFormModel $form)
	{
		if ($form->template->isUsed()) return $this->jsonFalse(self::FROZEN, 409);
		if (MstRecruitmentTemplateStepFormModel::where('kode_form', $form->kode)->exists()) {
			return $this->jsonFalse('A recruitment template has this form on a step. Remove it there first, or deactivate the form.', 409);
		}

		return $this->deleteOrConflict($form, 'Form');
	}

	/** GET /recruitment-form-templates/payroll-components?search= — active payroll salary components for a C&B line ({kode, nama}). */
	public function payrollComponents(\Illuminate\Http\Request $request)
	{
		$search = $request->query('search');

		return $this->jsonTrue(['data' => array_map(
			fn($row) => ['kode' => $row['kode'], 'nama' => $row['nama']],
			PayrollRates::components(is_string($search) && $search !== '' ? $search : null),
		)]);
	}

	/** tahapan_diizinkan: what HR sent (validated against the kind), else the kind's default. Empty = any. */
	private function steps(array $data, ?string $jenis): ?array
	{
		$steps = $data['tahapan_diizinkan'] ?? null;

		return $steps ? array_values($steps) : RecruitmentFormCatalog::allowedSteps($jenis);
	}

	private function withSystemFlags(array $sections, ?string $jenis): array
	{
		$system = RecruitmentFormCatalog::systemBindings($jenis);
		foreach ($sections as &$section) {
			foreach ($section['fields'] as &$field) {
				$field['sistem'] = in_array($field['binding'] ?? null, $system, true);
			}
		}

		return $sections;
	}
}
