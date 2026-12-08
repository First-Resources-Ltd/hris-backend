<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\MstSumberKandidatRequest;
use App\Recruitment\Models\MstSumberKandidatModel;
use Illuminate\Http\Request;

/** Candidate sources outside the job portal (mst_sumber_kandidat): the Source Name HR picks on a manual applicant. */
class MstSumberKandidatController extends BaseController
{
	/** GET /sumber-kandidat?aktif=0|1 — not paginated, it feeds a dropdown. */
	public function index(Request $request)
	{
		$rows = MstSumberKandidatModel::query()
			->when($request->has('aktif'), fn($q) => $q->where('aktif', $request->boolean('aktif')))
			->orderBy('nama')
			->get();

		return $this->jsonTrue(['data' => $rows]);
	}

	/** GET /sumber-kandidat/{kode} */
	public function show(MstSumberKandidatModel $sumberKandidat)
	{
		return $this->jsonTrue(['data' => $sumberKandidat]);
	}

	/** POST /sumber-kandidat */
	public function store(MstSumberKandidatRequest $request)
	{
		$nik = $this->nik($request);
		$row = MstSumberKandidatModel::create([...$request->validated(), 'created_by' => $nik, 'updated_by' => $nik]);

		return $this->jsonTrue(['data' => $row->refresh(), 'message' => 'Candidate source created successfully.']);
	}

	/** PUT/PATCH /sumber-kandidat/{kode} */
	public function update(MstSumberKandidatRequest $request, MstSumberKandidatModel $sumberKandidat)
	{
		$sumberKandidat->update([...$request->validated(), 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $sumberKandidat->refresh(), 'message' => 'Candidate source updated successfully.']);
	}

	/** DELETE /sumber-kandidat/{kode} — refused while an applicant or candidate uses it; set aktif = false instead. */
	public function destroy(MstSumberKandidatModel $sumberKandidat)
	{
		return $this->deleteOrConflict($sumberKandidat, 'Candidate source');
	}
}
