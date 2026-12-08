<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\InterviewTemplateRequest;
use App\Recruitment\Models\MstInterviewTemplateModel;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Interview templates (mst_interview_template): criteria with their weights, the scale and the scoring rules, assigned to PTKs
 * and recruiters; one is the default. An interviewer gets the template of the PTK, else of its recruiter, else the default
 * (MstInterviewTemplateModel::forTalentRequest). Editing a template only affects interviewers added afterwards.
 */
class InterviewTemplateController extends BaseController
{
	/** GET /interview-template?search=&per_page= — search matches the template name. */
	public function index(Request $request)
	{
		$search = $request->query('search');
		$paginator = MstInterviewTemplateModel::query()
			->withCount('kriteria as jumlah_kriteria')
			->when($search, fn($q) => $q->where('nama', 'like', "%$search%"))
			->orderByDesc('is_default')
			->orderBy('nama')
			->paginate($this->perPage($request));

		$paginator->getCollection()->transform(fn($template) => [
			...$template->toArray(),
			'ptk' => $template->ptkKodes(),
			'recruiters' => $this->people($template->recruiterNiks()),
		]);

		return $this->jsonPaginated($paginator);
	}

	/** GET /interview-template/dropdown — feeds copy_from. */
	public function dropdown()
	{
		return $this->jsonTrue(['data' => MstInterviewTemplateModel::query()
			->select(['id', 'nama', 'is_default'])
			->orderBy('nama')
			->get()]);
	}

	/** GET /interview-template/{id} — with its criteria (in order, with weights), rules, PTKs and recruiters. */
	public function show(MstInterviewTemplateModel $template)
	{
		return $this->jsonTrue(['data' => $this->present($template)]);
	}

	/**
	 * POST /interview-template {nama, is_default?, skor_min?, skor_max?, panduan_skor?, batas_lanjut?, batas_pertimbangkan?,
	 * min_karakter_catatan?, kriteria?, ptk?, recruiters?, copy_from?} — copy_from fills what is not sent (criteria with their
	 * weights, scale and rules). Marking it default unmarks the previous one.
	 */
	public function store(InterviewTemplateRequest $request)
	{
		$data = $request->validated();
		$source = isset($data['copy_from']) ? MstInterviewTemplateModel::find($data['copy_from']) : null;
		$settings = array_keys(array_flip(['skor_min', 'skor_max', ...MstInterviewTemplateModel::RULES]));
		$kriteria = $data['kriteria'] ?? ($source ? $this->kriteriaOf($source) : []);

		$nik = $this->nik($request);
		$template = DB::transaction(function () use ($data, $source, $settings, $kriteria, $nik) {
			$template = MstInterviewTemplateModel::create([
				...($source ? $source->only($settings) : []),
				...array_intersect_key($data, array_flip(['nama', 'is_default', ...$settings])),
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			if ($template->is_default) $template->makeDefault();
			$template->syncKriteria($kriteria);
			if (isset($data['ptk'])) $template->syncAssignments('ptk', $data['ptk']);
			if (isset($data['recruiters'])) $template->syncAssignments('recruiter', $data['recruiters']);

			return $template;
		});

		return $this->jsonTrue(['data' => $this->present($template->refresh()), 'message' => 'Interview template created successfully.']);
	}

	/** PUT/PATCH /interview-template/{id} — kriteria, ptk and recruiters each replace the whole list. */
	public function update(InterviewTemplateRequest $request, MstInterviewTemplateModel $template)
	{
		$data = $request->validated();

		$nik = $this->nik($request);
		DB::transaction(function () use ($template, $data, $nik) {
			$fields = ['nama', 'is_default', 'skor_min', 'skor_max', ...MstInterviewTemplateModel::RULES];
			$template->update([...array_intersect_key($data, array_flip($fields)), 'updated_by' => $nik]);
			if ($template->is_default) $template->makeDefault();
			if (array_key_exists('kriteria', $data)) $template->syncKriteria($data['kriteria']);
			if (array_key_exists('ptk', $data)) $template->syncAssignments('ptk', $data['ptk']);
			if (array_key_exists('recruiters', $data)) $template->syncAssignments('recruiter', $data['recruiters']);
		});

		return $this->jsonTrue(['data' => $this->present($template->refresh()), 'message' => 'Interview template updated successfully.']);
	}

	/** DELETE /interview-template/{id} — sessions keep the criteria already pre-filled; its PTKs and recruiters fall back. */
	public function destroy(MstInterviewTemplateModel $template)
	{
		return $this->deleteOrConflict($template, 'Interview template');
	}

	private function present(MstInterviewTemplateModel $template): array
	{
		$ptk = $template->ptkKodes();
		$lowongan = $ptk ? TalentRequest::lowongan($ptk) : [];

		return [
			...$template->toArray(),
			'ptk' => array_map(fn($kode) => [
				'kode' => $kode,
				'posisi' => $lowongan[$kode]['posisi'] ?? null,
				'department' => $lowongan[$kode]['department'] ?? null,
			], $ptk),
			'recruiters' => $this->people($template->recruiterNiks()),
			'kriteria' => $template->kriteria()->get()->map(fn($kriteria) => [
				'id' => $kriteria->id,
				'header' => $kriteria->header,
				'subheader' => $kriteria->subheader,
				'deskripsi' => $kriteria->deskripsi,
				'aktif' => $kriteria->aktif,
				'urutan' => $kriteria->pivot->urutan,
				'bobot' => $kriteria->pivot->bobot === null ? null : (float) $kriteria->pivot->bobot,
			]),
		];
	}

	/** The criteria of a template as {id, bobot} in order (copy_from). */
	private function kriteriaOf(MstInterviewTemplateModel $template): array
	{
		return $template->kriteria()->where('aktif', true)->get()
			->map(fn($kriteria) => ['id' => $kriteria->id, 'bobot' => $kriteria->pivot->bobot])->all();
	}

	/** [{nik, nama}] in the given order. */
	private function people(array $niks): array
	{
		$names = $niks ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->whereIn('nik', $niks)->pluck('nama', 'nik') : collect();

		return array_map(fn($nik) => ['nik' => $nik, 'nama' => $names[$nik] ?? null], $niks);
	}
}
