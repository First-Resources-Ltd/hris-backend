<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\McuTemplateRequest;
use App\Recruitment\Models\MstMcuTemplateModel;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * MCU templates (mst_mcu_template): the examinations the MCU letter lists, assigned to PTKs and recruiters; one is the
 * default. A letter lists the template of the PTK, else of its recruiter, else the default
 * (MstMcuTemplateModel::forTalentRequest), read each time it is generated.
 */
class McuTemplateController extends BaseController
{
	/** GET /mcu-template?search=&per_page= — search matches the template name. */
	public function index(Request $request)
	{
		$search = $request->query('search');
		$paginator = MstMcuTemplateModel::query()
			->withCount('items as jumlah_item')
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

	/** GET /mcu-template/dropdown — feeds copy_from. */
	public function dropdown()
	{
		return $this->jsonTrue(['data' => MstMcuTemplateModel::query()
			->select(['id', 'nama', 'is_default'])
			->orderBy('nama')
			->get()]);
	}

	/** GET /mcu-template/{id} — with its examinations (in order), PTKs and recruiters. */
	public function show(MstMcuTemplateModel $template)
	{
		return $this->jsonTrue(['data' => $this->present($template)]);
	}

	/**
	 * POST /mcu-template {nama, is_default?, items?, ptk?, recruiters?, copy_from?} — copy_from fills the examinations when
	 * items is not sent. Marking it default unmarks the previous one.
	 */
	public function store(McuTemplateRequest $request)
	{
		$data = $request->validated();
		$source = isset($data['copy_from']) ? MstMcuTemplateModel::find($data['copy_from']) : null;
		$items = $data['items'] ?? ($source ? $source->items->map->only(['nama', 'usia_di_atas'])->all() : []);

		$nik = $this->nik($request);
		$template = DB::transaction(function () use ($data, $items, $nik) {
			$template = MstMcuTemplateModel::create([
				...array_intersect_key($data, array_flip(['nama', 'is_default'])),
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			if ($template->is_default) $template->makeDefault();
			$template->syncItems($items);
			if (isset($data['ptk'])) $template->syncAssignments('ptk', $data['ptk']);
			if (isset($data['recruiters'])) $template->syncAssignments('recruiter', $data['recruiters']);

			return $template;
		});

		return $this->jsonTrue(['data' => $this->present($template->refresh()), 'message' => 'MCU template created successfully.']);
	}

	/** PUT/PATCH /mcu-template/{id} — items, ptk and recruiters each replace the whole list. */
	public function update(McuTemplateRequest $request, MstMcuTemplateModel $template)
	{
		$data = $request->validated();

		$nik = $this->nik($request);
		DB::transaction(function () use ($template, $data, $nik) {
			$template->update([...array_intersect_key($data, array_flip(['nama', 'is_default'])), 'updated_by' => $nik]);
			if ($template->is_default) $template->makeDefault();
			if (array_key_exists('items', $data)) $template->syncItems($data['items']);
			if (array_key_exists('ptk', $data)) $template->syncAssignments('ptk', $data['ptk']);
			if (array_key_exists('recruiters', $data)) $template->syncAssignments('recruiter', $data['recruiters']);
		});

		return $this->jsonTrue(['data' => $this->present($template->refresh()), 'message' => 'MCU template updated successfully.']);
	}

	/** DELETE /mcu-template/{id} — not the default one; its PTKs and recruiters fall back. */
	public function destroy(MstMcuTemplateModel $template)
	{
		if ($template->is_default) {
			return $this->jsonFalse('The default MCU template cannot be deleted. Make another template the default first.', 409);
		}

		return $this->deleteOrConflict($template, 'MCU template');
	}

	private function present(MstMcuTemplateModel $template): array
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
			'items' => $template->items->map->only(['id', 'urutan', 'nama', 'usia_di_atas'])->values(),
		];
	}

	/** [{nik, nama}] in the given order. */
	private function people(array $niks): array
	{
		$names = $niks ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->whereIn('nik', $niks)->pluck('nama', 'nik') : collect();

		return array_map(fn($nik) => ['nik' => $nik, 'nama' => $names[$nik] ?? null], $niks);
	}
}
