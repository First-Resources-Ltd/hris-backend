<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\ScreeningReviewStatus;
use App\Recruitment\Http\Requests\RecruitmentTemplateRequest;
use App\Recruitment\Models\MstRecruitmentTemplateModel;
use App\Recruitment\Models\MstRecruitmentTemplateRecruiterModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCandidateScreeningReviewModel;
use App\Recruitment\Support\CandidateProcessSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Recruitment process templates (mst_recruitment_template): the steps in stages and the forms of each step, the recruiters who use
 * them and the default one (for recruiters without their own). A PTK has no template of its own: when HR picks a candidate, the
 * PTK's recruiter's template (MstRecruitmentTemplateModel::forRecruiter) is copied into the candidate's process. So a template can
 * always be edited or deleted; candidates already picked keep their copy. TODO: which HR logins may manage templates (any for now).
 */
class RecruitmentTemplateController extends BaseController
{
	/** GET /recruitment-templates?search=&aktif=1|0&per_page= — the default first, then newest first, with the recruiters and the process. */
	public function index(Request $request)
	{
		$paginator = MstRecruitmentTemplateModel::query()
			->when($request->query('search'), fn($q, $search) => $q->where('nama', 'like', "%$search%"))
			->when($request->has('aktif') && $request->query('aktif') !== '', fn($q) => $q->where('aktif', $request->boolean('aktif')))
			->orderByDesc('is_default')->orderByDesc('created_at')->orderByDesc('kode')
			->paginate($this->perPage($request));

		$paginator->getCollection()->transform(fn($template) => $this->present($template));

		return $this->jsonPaginated($paginator);
	}

	/** GET /recruitment-templates/dropdown — active templates, for the duplicate screen. */
	public function dropdown()
	{
		return $this->jsonTrue(['data' => MstRecruitmentTemplateModel::where('aktif', true)->orderByDesc('is_default')->orderBy('nama')->get(['kode', 'nama', 'is_default'])]);
	}

	/** GET /recruitment-templates/{kode} */
	public function show(MstRecruitmentTemplateModel $template)
	{
		return $this->jsonTrue(['data' => $this->present($template)]);
	}

	/** POST /recruitment-templates {nama, aktif?, is_default?, kode_form_template, recruiters?, steps} */
	public function store(RecruitmentTemplateRequest $request)
	{
		$data = $request->validated();
		if ($error = $this->checkAssignment($data, null)) return $this->jsonFalse($error, 409);
		$nik = $this->nik($request);

		$template = DB::transaction(function () use ($data, $nik) {
			$template = MstRecruitmentTemplateModel::createWithKode([
				'nama' => $data['nama'], 'aktif' => $data['aktif'] ?? true, 'kode_form_template' => $data['kode_form_template'],
				'created_by' => $nik, 'updated_by' => $nik,
			]);
			$template->syncSteps($data['steps'], $nik);
			$this->syncAssignment($template, $data, $nik);

			return $template;
		});

		return $this->jsonTrue(['data' => $this->present($template->refresh()), 'message' => 'Recruitment template created successfully.']);
	}

	/**
	 * PUT/PATCH /recruitment-templates/{kode} {nama?, aktif?, is_default?, kode_form_template?, recruiters?, steps?} — everything,
	 * whenever (the user's call, 2026-10-27): the template only fixes the recruitment process, so every PTK follows the edit for the
	 * candidates picked from then on. New steps also reach the candidates in process picked with this template (2026-10-30,
	 * CandidateProcessSync): steps it no longer has go unless decided, new ones come in, the stages follow it.
	 */
	public function update(RecruitmentTemplateRequest $request, MstRecruitmentTemplateModel $template)
	{
		$data = $request->validated();
		if ($error = $this->checkAssignment($data, $template)) return $this->jsonFalse($error, 409);
		// dropping screening cancels the approvals still waiting for the PTK users: HR confirms first (cancel_pending_reviews)
		if (array_key_exists('steps', $data) && !$request->boolean('cancel_pending_reviews')
			&& !in_array(RecruitmentStep::Screening->value, array_column($data['steps'], 'tahapan'), true)) {
			$waiting = $this->candidatesWaitingAtScreening($template);
			if ($waiting) {
				return $this->jsonFalse(['message' => count($waiting) . ' candidate(s) are waiting for the PTK users to approve their screening. Removing screening cancels these approvals and notifies the users.',
					'data' => ['reason' => 'pending_screening_reviews', 'candidates' => $waiting]], 409);
			}
		}

		$nik = $this->nik($request);
		DB::transaction(function () use ($template, $data, $nik) {
			$template->update([...array_intersect_key($data, array_flip(['nama', 'aktif', 'kode_form_template'])), 'updated_by' => $nik]);
			if (array_key_exists('steps', $data)) {
				$template->syncSteps($data['steps'], $nik);
				CandidateProcessSync::template($template->refresh(), $nik);
			}
			$this->syncAssignment($template, $data, $nik);
		});

		return $this->jsonTrue(['data' => $this->present($template->refresh()), 'message' => 'Recruitment template updated successfully.']);
	}

	/** Candidates in process on this template whose screening waits for the PTK users: [{kode, nama, kode_talent_request}]. */
	private function candidatesWaitingAtScreening(MstRecruitmentTemplateModel $template): array
	{
		return TrnCandidateModel::where('kode_recruitment_template', $template->kode)
			->where('status_rekrutmen', RecruitmentStatus::InProcess->value)
			->whereIn('kode', TrnCandidateScreeningReviewModel::whereIn('status', [ScreeningReviewStatus::WaitingManager->value, ScreeningReviewStatus::Pending->value])->select('kode_candidate'))
			->get()->map(fn($c) => ['kode' => $c->kode, 'nama' => $c->fullName(), 'kode_talent_request' => $c->kode_talent_request])->values()->all();
	}

	/** DELETE /recruitment-templates/{kode} — only a template no PTK has used and that is not the default (409). Its recruiters fall back to the default. */
	public function destroy(MstRecruitmentTemplateModel $template)
	{
		if ($template->is_default) return $this->jsonFalse('This is the default template. Make another template the default first.', 409);

		return $this->deleteOrConflict($template, 'Recruitment template');
	}

	/** POST /recruitment-templates/{kode}/duplicate {nama?} — a copy of the steps and forms, active, not the default, with no recruiters. */
	public function duplicate(Request $request, MstRecruitmentTemplateModel $template)
	{
		$nama = trim((string) $request->input('nama'));
		if (mb_strlen($nama) > 150) return $this->jsonFalse(['message' => 'Recruitment template validation failed.', 'data' => ['nama' => ['The nama field must not be greater than 150 characters.']]]);

		$nik = $this->nik($request);
		$copy = DB::transaction(function () use ($template, $nama, $nik) {
			$copy = MstRecruitmentTemplateModel::createWithKode([
				'nama' => $nama !== '' ? $nama : mb_substr($template->nama . ' (copy)', 0, 150), 'aktif' => true,
				'kode_form_template' => $template->kode_form_template, 'created_by' => $nik, 'updated_by' => $nik,
			]);
			$copy->syncSteps($template->steps()->with('forms')->get()->map(fn($step) => [
				'tahapan' => $step->tahapan->value, 'urutan' => $step->urutan, 'forms' => $step->forms->pluck('kode_form')->filter()->values()->all(),
			])->all(), $nik);

			return $copy;
		});

		return $this->jsonTrue(['data' => $this->present($copy->refresh()), 'message' => 'Recruitment template duplicated successfully.']);
	}

	/**
	 * GET /recruitment-templates/preview?nik_recruiter= — the process a PTK of that recruiter gets (their template, else the default),
	 * read-only. No nik = the default. 404 when none applies.
	 */
	public function preview(Request $request)
	{
		$nik = trim((string) $request->query('nik_recruiter'));
		$template = MstRecruitmentTemplateModel::forRecruiter($nik === '' ? null : $nik);
		if (!$template) return $this->jsonFalse('No recruitment template applies: the recruiter has none and there is no active default template.', 404);

		return $this->jsonTrue(['data' => $template->process()]);
	}

	/** The default must stay active, and the default flag cannot simply be removed (another template takes it over instead). */
	private function checkAssignment(array $data, ?MstRecruitmentTemplateModel $template): ?string
	{
		$default = $data['is_default'] ?? $template?->is_default ?? false;
		$aktif = $data['aktif'] ?? $template?->aktif ?? true;
		if ($default && !$aktif) return 'The default template must be active.';
		if ($template?->is_default && array_key_exists('is_default', $data) && !$data['is_default']) {
			return 'Make another template the default instead; there must always be one.';
		}

		return null;
	}

	/** Applies is_default (unmarks the previous default) and recruiters (replaces the list; a recruiter on another template moves here). */
	private function syncAssignment(MstRecruitmentTemplateModel $template, array $data, ?string $nik): void
	{
		if (!empty($data['is_default']) && !$template->is_default) {
			MstRecruitmentTemplateModel::where('is_default', true)->update(['is_default' => false, 'updated_by' => $nik]);
			$template->update(['is_default' => true, 'updated_by' => $nik]);
		}

		if (array_key_exists('recruiters', $data)) {
			$recruiters = array_values(array_unique($data['recruiters']));
			MstRecruitmentTemplateRecruiterModel::where('kode_template', $template->kode)->whereNotIn('nik', $recruiters)->delete();
			MstRecruitmentTemplateRecruiterModel::whereIn('nik', $recruiters)->where('kode_template', '!=', $template->kode)->delete();
			$have = MstRecruitmentTemplateRecruiterModel::where('kode_template', $template->kode)->pluck('nik')->all();
			foreach (array_diff($recruiters, $have) as $recruiter) {
				MstRecruitmentTemplateRecruiterModel::createWithKode([
					'kode_template' => $template->kode, 'nik' => $recruiter, 'created_by' => $nik, 'updated_by' => $nik,
				]);
			}
		}
	}

	private function present(MstRecruitmentTemplateModel $template): array
	{
		$ptk = $template->ptkCount();
		$recruiters = $template->recruiters()->pluck('nik')->all();
		$names = $recruiters ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->whereIn('nik', $recruiters)->pluck('nama', 'nik') : collect();

		return [
			'kode' => $template->kode,
			'nama' => $template->nama,
			'aktif' => $template->aktif,
			'is_default' => $template->is_default,
			'kode_form_template' => $template->kode_form_template,
			'nama_form_template' => $template->formTemplate?->nama,
			'recruiters' => array_map(fn($recruiter) => ['nik' => $recruiter, 'nama' => $names[$recruiter] ?? null], $recruiters),
			'jumlah_ptk' => $ptk,
			// PTKs following it now (information only: it can still be edited and deleted)
			'digunakan' => $ptk > 0,
			'stages' => $template->process()['stages'],
			'created_at' => $template->created_at?->format('Y-m-d H:i:s'),
			'created_by' => $template->created_by,
			'updated_at' => $template->updated_at?->format('Y-m-d H:i:s'),
			'updated_by' => $template->updated_by,
		];
	}
}
