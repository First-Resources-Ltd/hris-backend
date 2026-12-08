<?php

namespace App\Recruitment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Positions (hr_master.mst_posisi), read-only: the master is managed elsewhere. */
class PosisiController extends BaseController
{
	/** GET /posisi/dropdown?search= — active positions with the names of their start and end level, not paginated. */
	public function dropdown(Request $request)
	{
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');

		$rows = DB::table($hrMaster . 'mst_posisi as p')
			->leftJoin($hrMaster . 'mst_tingkat_jabatan as ta', 'ta.kode', '=', 'p.kode_tingkat_jabatan_awal')
			->leftJoin($hrMaster . 'mst_tingkat_jabatan as tb', 'tb.kode', '=', 'p.kode_tingkat_jabatan_akhir')
			->where('p.aktif', 1)
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q
				->where('p.kode', 'like', "%$search%")
				->orWhere('p.nama', 'like', "%$search%")))
			->orderBy('p.nama')
			->orderBy('p.kode')
			->get(['p.kode', 'p.nama', 'p.kode_tingkat_jabatan_awal', 'ta.nama as nama_tingkat_jabatan_awal',
				'p.kode_tingkat_jabatan_akhir', 'tb.nama as nama_tingkat_jabatan_akhir']);

		return $this->jsonTrue(['data' => $rows->map(fn($row) => (array) $row)]);
	}
}
