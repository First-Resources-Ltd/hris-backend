<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\MstLabRequest;
use App\Recruitment\Models\MstLabModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Partner labs and clinics for the MCU (mst_lab). Codes are generated; an MCU points at one by kode_lab. */
class MstLabController extends BaseController
{
	/** GET /lab?search=&aktif=0|1&per_page= — the master-data screen. */
	public function index(Request $request)
	{
		$query = MstLabModel::query()
			->when($request->has('aktif'), fn($q) => $q->where('aktif', $request->boolean('aktif')))
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q
				->where('kode', 'like', "%$search%")
				->orWhere('nama', 'like', "%$search%")
				->orWhere('alamat', 'like', "%$search%")
				->orWhere('telp', 'like', "%$search%")))
			->orderBy('kode');

		return $this->jsonPaginated($query->paginate($this->perPage($request)));
	}

	/** GET /lab/dropdown?search= — active labs only, not paginated, it feeds the MCU form. */
	public function dropdown(Request $request)
	{
		$rows = MstLabModel::query()
			->select(MstLabModel::SUMMARY)
			->where('aktif', true)
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q
				->where('nama', 'like', "%$search%")
				->orWhere('alamat', 'like', "%$search%")))
			->orderBy('nama')
			->get();

		return $this->jsonTrue(['data' => $rows]);
	}

	/** GET /lab/{kode} */
	public function show(MstLabModel $lab)
	{
		return $this->jsonTrue(['data' => $lab]);
	}

	/** POST /lab {nama, alamat, telp?, aktif?} — the code is generated. */
	public function store(MstLabRequest $request)
	{
		$nik = $this->nik($request);
		$lab = DB::transaction(fn() => MstLabModel::create([
			...$request->validated(),
			'kode' => MstLabModel::nextKode(),
			'created_by' => $nik,
			'updated_by' => $nik,
		]));

		return $this->jsonTrue(['data' => $lab->refresh(), 'message' => 'Lab created successfully.']);
	}

	/** PUT/PATCH /lab/{kode} — MCUs always show the lab's current details. */
	public function update(MstLabRequest $request, MstLabModel $lab)
	{
		$lab->update([...$request->validated(), 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $lab->refresh(), 'message' => 'Lab updated successfully.']);
	}

	/** DELETE /lab/{kode} — refused while an MCU uses it; set aktif = false instead. */
	public function destroy(MstLabModel $lab)
	{
		return $this->deleteOrConflict($lab, 'Lab');
	}
}
