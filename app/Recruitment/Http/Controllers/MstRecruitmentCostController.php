<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\MstRecruitmentCostRequest;
use App\Recruitment\Models\MstRecruitmentCostModel;
use Illuminate\Http\Request;

/** The recruitment cost items (mst_recruitment_cost). Codes are generated. Spec 2026-11-05-recruitment-cost-design.md. */
class MstRecruitmentCostController extends BaseController
{
	/** GET /recruitment-cost?search=&aktif=0|1&per_page= — the master-data screen. */
	public function index(Request $request): mixed
	{
		$query = MstRecruitmentCostModel::query()
			->when($request->has('aktif'), fn($q) => $q->where('aktif', $request->boolean('aktif')))
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q
				->where('kode', 'like', "%$search%")
				->orWhere('nama', 'like', "%$search%")))
			->orderBy('kode');

		return $this->jsonPaginated($query->paginate($this->perPage($request)));
	}

	/** GET /recruitment-cost/{kode} */
	public function show(MstRecruitmentCostModel $recruitmentCost): mixed
	{
		return $this->jsonTrue(['data' => $recruitmentCost]);
	}

	/** POST /recruitment-cost {nama, tipe, input_proses, is_wajib?, aktif?} — the code is generated. */
	public function store(MstRecruitmentCostRequest $request): mixed
	{
		$nik = $this->nik($request);
		$item = MstRecruitmentCostModel::createWithKode([...$request->validated(), 'created_by' => $nik, 'updated_by' => $nik]);

		return $this->jsonTrue(['data' => $item->refresh(), 'message' => 'Recruitment cost created successfully.']);
	}

	/** PUT/PATCH /recruitment-cost/{kode} — recorded amounts keep the step and the type they were recorded under. */
	public function update(MstRecruitmentCostRequest $request, MstRecruitmentCostModel $recruitmentCost): mixed
	{
		$recruitmentCost->update([...$request->validated(), 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $recruitmentCost->refresh(), 'message' => 'Recruitment cost updated successfully.']);
	}

	/** DELETE /recruitment-cost/{kode} — refused once a candidate has an amount for it; set aktif = false instead. */
	public function destroy(MstRecruitmentCostModel $recruitmentCost): mixed
	{
		return $this->deleteOrConflict($recruitmentCost, 'Recruitment cost');
	}
}
