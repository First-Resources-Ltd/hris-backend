<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Models\MstRecruitmentSlaModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The PTK lead time per location (mst_recruitment_sla), read by the dashboard's SLA Achievement. Rows are the hr_master locations:
 * they are not added or deleted by hand, only their lead time is changed. Spec 2026-11-06-recruitment-dashboard-design.md.
 */
class RecruitmentSlaController extends BaseController
{
	/** GET /recruitment-sla?search=&per_page= — every location, with its name; a location new in hr_master gets its row first. */
	public function index(Request $request): mixed
	{
		$this->addNewLocations();
		$lokasi = resolve('db_prefix') . resolve('db_hr_master') . 'mst_lokasi';
		$query = DB::table((new MstRecruitmentSlaModel)->getTable() . ' as s')
			->leftJoin("$lokasi as l", 'l.kode', '=', 's.lokasi')
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q
				->where('s.lokasi', 'like', "%$search%")
				->orWhere('l.nama', 'like', "%$search%")))
			->orderBy('s.lokasi')
			->select(['s.id', 's.lokasi', 'l.nama as nama_lokasi', 's.lead_time_ptk', 's.updated_at']);

		return $this->jsonPaginated($query->paginate($this->perPage($request)));
	}

	/** PUT/PATCH /recruitment-sla/{id} {lead_time_ptk: 1..365} */
	public function update(Request $request, MstRecruitmentSlaModel $recruitmentSla): mixed
	{
		$validator = validator($request->all(), ['lead_time_ptk' => ['required', 'integer', 'min:1', 'max:365']]);
		if ($validator->fails()) {
			return $this->jsonFalse(['message' => 'Recruitment SLA validation failed.', 'data' => $validator->errors()->getMessages()], 400);
		}

		$recruitmentSla->update(['lead_time_ptk' => (int) $request->input('lead_time_ptk'), 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $recruitmentSla->refresh(), 'message' => 'Recruitment SLA updated successfully.']);
	}

	private function addNewLocations(): void
	{
		$table = (new MstRecruitmentSlaModel)->getTable();
		$missing = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_lokasi as l')
			->whereNotExists(fn($q) => $q->from($table . ' as s')->whereColumn('s.lokasi', 'l.kode'))
			->pluck('l.kode');
		if ($missing->isEmpty()) return;

		$now = now(resolve('app_timezone'));
		DB::table($table)->insertOrIgnore($missing->map(fn($kode) => [
			'lokasi' => $kode, 'lead_time_ptk' => MstRecruitmentSlaModel::defaultFor($kode), 'created_at' => $now, 'updated_at' => $now,
		])->all());
	}
}
