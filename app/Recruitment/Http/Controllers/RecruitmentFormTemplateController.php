<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\RecruitmentFormTemplateRequest;
use App\Recruitment\Models\MstRecruitmentFormModel;
use App\Recruitment\Models\MstRecruitmentFormTemplateModel;
use App\Recruitment\Support\RecruitmentFormCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Form templates (mst_recruitment_form_template): sets of candidate forms. A recruitment template picks one and its steps use that
 * set's forms. One set is the default, preselected for new recruitment templates. A set whose forms a candidate's process holds
 * is frozen: its forms' content can no longer change; HR duplicates it instead. The forms: RecruitmentFormController.
 */
class RecruitmentFormTemplateController extends BaseController
{
	/** GET /recruitment-form-templates?search=&aktif=1|0&per_page= — the default first, then newest first, with the forms in short. */
	public function index(Request $request)
	{
		$paginator = MstRecruitmentFormTemplateModel::query()
			->when($request->query('search'), fn($q, $search) => $q->where('nama', 'like', "%$search%"))
			->when($request->has('aktif') && $request->query('aktif') !== '', fn($q) => $q->where('aktif', $request->boolean('aktif')))
			->orderByDesc('is_default')->orderByDesc('created_at')->orderByDesc('kode')
			->paginate($this->perPage($request));

		$paginator->getCollection()->transform(fn($template) => $this->present($template));

		return $this->jsonPaginated($paginator);
	}

	/** GET /recruitment-form-templates/dropdown — active sets with their active forms, for the recruitment template screen. */
	public function dropdown()
	{
		$templates = MstRecruitmentFormTemplateModel::where('aktif', true)->orderByDesc('is_default')->orderBy('nama')->get();

		return $this->jsonTrue(['data' => $templates->map(fn($template) => [
			'kode' => $template->kode,
			'nama' => $template->nama,
			'is_default' => $template->is_default,
			'forms' => $template->forms()->where('aktif', true)->get()->map(fn($form) => $form->summary())->values(),
		])->values()]);
	}

	/** GET /recruitment-form-templates/catalog — field types, option lists, kinds of form and their binding targets. */
	public function catalog()
	{
		return $this->jsonTrue(['data' => RecruitmentFormCatalog::all()]);
	}

	/** GET /recruitment-form-templates/{kode} */
	public function show(MstRecruitmentFormTemplateModel $formTemplate)
	{
		return $this->jsonTrue(['data' => $this->present($formTemplate)]);
	}

	/** POST /recruitment-form-templates {nama, deskripsi?, aktif?, is_default?} — an empty set; add the forms next. */
	public function store(RecruitmentFormTemplateRequest $request)
	{
		$data = $request->validated();
		if ($error = $this->checkDefault($data, null)) return $this->jsonFalse($error, 409);
		$nik = $this->nik($request);

		$template = DB::transaction(function () use ($data, $nik) {
			$template = MstRecruitmentFormTemplateModel::createWithKode([
				'nama' => $data['nama'], 'deskripsi' => $data['deskripsi'] ?? null, 'aktif' => $data['aktif'] ?? true,
				'created_by' => $nik, 'updated_by' => $nik,
			]);
			$this->applyDefault($template, $data, $nik);

			return $template;
		});

		return $this->jsonTrue(['data' => $this->present($template->refresh()), 'message' => 'Form template created successfully.']);
	}

	/** PUT/PATCH /recruitment-form-templates/{kode} {nama?, deskripsi?, aktif?, is_default?} — allowed on a frozen set too. */
	public function update(RecruitmentFormTemplateRequest $request, MstRecruitmentFormTemplateModel $formTemplate)
	{
		$data = $request->validated();
		if ($error = $this->checkDefault($data, $formTemplate)) return $this->jsonFalse($error, 409);
		$nik = $this->nik($request);

		DB::transaction(function () use ($formTemplate, $data, $nik) {
			$formTemplate->update([...array_intersect_key($data, array_flip(['nama', 'deskripsi', 'aktif'])), 'updated_by' => $nik]);
			$this->applyDefault($formTemplate, $data, $nik);
		});

		return $this->jsonTrue(['data' => $this->present($formTemplate->refresh()), 'message' => 'Form template updated successfully.']);
	}

	/** DELETE /recruitment-form-templates/{kode} — only a set no recruitment template picked and that is not the default (409). */
	public function destroy(MstRecruitmentFormTemplateModel $formTemplate)
	{
		if ($formTemplate->is_default) return $this->jsonFalse('This is the default form template. Make another one the default first.', 409);
		if ($formTemplate->recruitmentTemplates()->exists()) {
			return $this->jsonFalse('A recruitment template uses this form template, so it cannot be deleted. Deactivate it instead.', 409);
		}

		return $this->deleteOrConflict($formTemplate, 'Form template');
	}

	/** POST /recruitment-form-templates/{kode}/duplicate {nama?} — a copy of every form and its content, active, not the default. */
	public function duplicate(Request $request, MstRecruitmentFormTemplateModel $formTemplate)
	{
		$nama = trim((string) $request->input('nama'));
		if (mb_strlen($nama) > 150) return $this->jsonFalse(['message' => 'Form template validation failed.', 'data' => ['nama' => ['The nama field must not be greater than 150 characters.']]]);

		$nik = $this->nik($request);
		$copy = DB::transaction(function () use ($formTemplate, $nama, $nik) {
			$copy = MstRecruitmentFormTemplateModel::createWithKode([
				'nama' => $nama !== '' ? $nama : mb_substr($formTemplate->nama . ' (copy)', 0, 150), 'deskripsi' => $formTemplate->deskripsi,
				'aktif' => true, 'created_by' => $nik, 'updated_by' => $nik,
			]);
			foreach ($formTemplate->forms()->get() as $form) {
				$definition = $form->definition();
				MstRecruitmentFormModel::createWithKode([
					'kode_form_template' => $copy->kode,
					...$form->only(['nama', 'deskripsi', 'diisi_di', 'tahapan_diizinkan', 'urutan', 'aktif']),
					'jenis_form' => $form->jenis_form?->value,
					'created_by' => $nik, 'updated_by' => $nik,
				])->syncSections(json_decode(json_encode($definition['sections']), true), $nik);
			}

			return $copy;
		});

		return $this->jsonTrue(['data' => $this->present($copy->refresh()), 'message' => 'Form template duplicated successfully.']);
	}

	/** The default must stay active, and the default flag cannot simply be removed (another set takes it over instead). */
	private function checkDefault(array $data, ?MstRecruitmentFormTemplateModel $template): ?string
	{
		$default = $data['is_default'] ?? $template?->is_default ?? false;
		$aktif = $data['aktif'] ?? $template?->aktif ?? true;
		if ($default && !$aktif) return 'The default form template must be active.';
		if ($template?->is_default && array_key_exists('is_default', $data) && !$data['is_default']) {
			return 'Make another form template the default instead; there must always be one.';
		}

		return null;
	}

	private function applyDefault(MstRecruitmentFormTemplateModel $template, array $data, ?string $nik): void
	{
		if (empty($data['is_default']) || $template->is_default) return;
		MstRecruitmentFormTemplateModel::where('is_default', true)->update(['is_default' => false, 'updated_by' => $nik]);
		$template->update(['is_default' => true, 'updated_by' => $nik]);
	}

	private function present(MstRecruitmentFormTemplateModel $template): array
	{
		$used = $template->isUsed();

		return [
			'kode' => $template->kode,
			'nama' => $template->nama,
			'deskripsi' => $template->deskripsi,
			'aktif' => $template->aktif,
			'is_default' => $template->is_default,
			'forms' => $template->forms()->get()->map(fn($form) => $form->summary())->values(),
			'recruitment_templates' => $template->recruitmentTemplates()->orderBy('nama')->get(['kode', 'nama']),
			// frozen once a candidate's process holds one of its forms
			'digunakan' => $used,
			'created_at' => $template->created_at?->format('Y-m-d H:i:s'),
			'created_by' => $template->created_by,
			'updated_at' => $template->updated_at?->format('Y-m-d H:i:s'),
			'updated_by' => $template->updated_by,
		];
	}
}
