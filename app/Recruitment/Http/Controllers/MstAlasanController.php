<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\MstAlasanRequest;
use App\Recruitment\Models\MstAlasanModel;
use Illuminate\Http\Request;

/** Reasons for releasing or blacklisting a candidate (mst_alasan). */
class MstAlasanController extends BaseController
{
	/** GET /alasan?search=&aktif=0|1&kategori=umum|offering&per_page= — the master-data screen. */
	public function index(Request $request)
	{
		$query = MstAlasanModel::query()
			->when($request->has('aktif'), fn($q) => $q->where('aktif', $request->boolean('aktif')))
			->when($request->filled('kategori'), fn($q) => $q->where('kategori', $request->input('kategori')))
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q
				->where('kode', 'like', "%$search%")
				->orWhere('nama', 'like', "%$search%")))
			->orderBy('kode');

		return $this->jsonPaginated($query->paginate($this->perPage($request)));
	}

	/** GET /alasan/dropdown?kategori=umum|offering — active reasons only, not paginated; wajib_catatan = the notes are required. */
	public function dropdown(Request $request)
	{
		$rows = MstAlasanModel::query()
			->select(['kode', 'nama', 'wajib_catatan'])
			->where('aktif', true)
			->when($request->filled('kategori'), fn($q) => $q->where('kategori', $request->input('kategori')))
			// "Lainnya" (notes required) last
			->orderBy('wajib_catatan')
			->orderBy('nama')
			->get();

		return $this->jsonTrue(['data' => $rows]);
	}

	/** GET /alasan/{kode} */
	public function show(MstAlasanModel $alasan)
	{
		return $this->jsonTrue(['data' => $alasan]);
	}

	/** POST /alasan */
	public function store(MstAlasanRequest $request)
	{
		$nik = $this->nik($request);
		$alasan = MstAlasanModel::create([...$request->validated(), 'created_by' => $nik, 'updated_by' => $nik]);

		return $this->jsonTrue(['data' => $alasan->refresh(), 'message' => 'Alasan created successfully.']);
	}

	/** PUT/PATCH /alasan/{kode} */
	public function update(MstAlasanRequest $request, MstAlasanModel $alasan)
	{
		$alasan->update([...$request->validated(), 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $alasan->refresh(), 'message' => 'Alasan updated successfully.']);
	}

	/** DELETE /alasan/{kode} — refused while a talent pool row uses it; set aktif = false instead. */
	public function destroy(MstAlasanModel $alasan)
	{
		return $this->deleteOrConflict($alasan, 'Alasan');
	}
}
