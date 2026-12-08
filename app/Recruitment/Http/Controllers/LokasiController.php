<?php

namespace App\Recruitment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Work locations (hr_master.mst_lokasi), read-only: the master is managed elsewhere. */
class LokasiController extends BaseController
{
	/** GET /lokasi/dropdown?search= — active locations with their group and type names, not paginated. */
	public function dropdown(Request $request)
	{
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');

		$rows = DB::table($hrMaster . 'mst_lokasi as l')
			->leftJoin($hrMaster . 'mst_lokasi_grup as g', 'g.kode', '=', 'l.kode_lokasi_grup')
			->leftJoin($hrMaster . 'mst_tipe_lokasi as t', 't.kode', '=', 'l.kode_tipe_lokasi')
			->where('l.aktif', 1)
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q
				->where('l.kode', 'like', "%$search%")
				->orWhere('l.nama', 'like', "%$search%")
				->orWhere('g.nama', 'like', "%$search%")))
			->orderBy('l.nama')
			->orderBy('l.kode')
			->get(['l.kode', 'l.nama', 'l.kode_lokasi_grup', 'g.nama as nama_lokasi_grup',
				'l.kode_tipe_lokasi', 't.nama as nama_tipe_lokasi', 'l.kode_kota as kota']);

		return $this->jsonTrue(['data' => $rows->map(fn($row) => (array) $row)]);
	}
}
