<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\MstDokumenRequest;
use App\Recruitment\Models\MstDokumenModel;
use Illuminate\Http\Request;

/** Document types HR can ask a candidate for (mst_dokumen). */
class MstDokumenController extends BaseController
{
	/** GET /dokumen?aktif=0|1 — not paginated, it feeds a checklist. */
	public function index(Request $request)
	{
		$rows = MstDokumenModel::query()
			->when($request->has('aktif'), fn($q) => $q->where('aktif', $request->boolean('aktif')))
			->orderBy('kode')
			->get();

		return $this->jsonTrue(['data' => $rows]);
	}

	/** GET /dokumen/{kode} */
	public function show(MstDokumenModel $dokumen)
	{
		return $this->jsonTrue(['data' => $dokumen]);
	}

	/** POST /dokumen */
	public function store(MstDokumenRequest $request)
	{
		$nik = $this->nik($request);
		$dokumen = MstDokumenModel::create([...$request->validated(), 'created_by' => $nik, 'updated_by' => $nik]);

		return $this->jsonTrue(['data' => $dokumen->refresh(), 'message' => 'Dokumen created successfully.']);
	}

	/** PUT/PATCH /dokumen/{kode} */
	public function update(MstDokumenRequest $request, MstDokumenModel $dokumen)
	{
		$dokumen->update([...$request->validated(), 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $dokumen->refresh(), 'message' => 'Dokumen updated successfully.']);
	}

	/** DELETE /dokumen/{kode} — refused while a document request uses it; set aktif = false instead. */
	public function destroy(MstDokumenModel $dokumen)
	{
		return $this->deleteOrConflict($dokumen, 'Dokumen');
	}
}
