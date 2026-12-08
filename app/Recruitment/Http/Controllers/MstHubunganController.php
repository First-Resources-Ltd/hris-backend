<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\MstHubunganRequest;
use App\Recruitment\Models\MstHubunganModel;
use Illuminate\Http\Request;

/** Relationship types (mst_hubungan). */
class MstHubunganController extends BaseController
{
	/** GET /hubungan?aktif=0|1 — not paginated, it feeds a dropdown. */
	public function index(Request $request)
	{
		$rows = MstHubunganModel::query()
			->when($request->has('aktif'), fn($q) => $q->where('aktif', $request->boolean('aktif')))
			// darurat=1: only the emergency contact relations HRIS takes
			->when($request->boolean('darurat'), fn($q) => $q->whereIn('kode', \App\Recruitment\Support\HrisTransfer::emergencyRelationCodes()))
			->orderBy('kode')
			->get();

		return $this->jsonTrue(['data' => $rows]);
	}

	/** GET /hubungan/{kode} */
	public function show(MstHubunganModel $hubungan)
	{
		return $this->jsonTrue(['data' => $hubungan]);
	}

	/** POST /hubungan */
	public function store(MstHubunganRequest $request)
	{
		$nik = $this->nik($request);
		$hubungan = MstHubunganModel::create([...$request->validated(), 'created_by' => $nik, 'updated_by' => $nik]);

		return $this->jsonTrue(['data' => $hubungan->refresh(), 'message' => 'Hubungan created successfully.']);
	}

	/** PUT/PATCH /hubungan/{kode} */
	public function update(MstHubunganRequest $request, MstHubunganModel $hubungan)
	{
		$hubungan->update([...$request->validated(), 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $hubungan->refresh(), 'message' => 'Hubungan updated successfully.']);
	}

	/** DELETE /hubungan/{kode} — refused while a candidate detail uses it; set aktif = false instead. */
	public function destroy(MstHubunganModel $hubungan)
	{
		return $this->deleteOrConflict($hubungan, 'Hubungan');
	}
}
