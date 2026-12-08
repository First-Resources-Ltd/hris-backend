<?php

namespace App\Recruitment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The kinds of hire a PTK may have, from hr_master.mst_tipe_karyawan, read-only: the active ones HRIS marks is_ptk = 1. check_so
 * says whether a PTK of that kind takes a vacant slot of the org structure (1) or is outside the structure budget (0, filed in ESS).
 */
class TipeKaryawanController extends BaseController
{
	/** GET /tipe-karyawan/dropdown?search= — `bulan` is the usual length in months (0 = no end). */
	public function dropdown(Request $request)
	{
		$rows = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_tipe_karyawan')
			->where('is_ptk', 1)
			->where('aktif', 1)
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q->where('kode', 'like', "%$search%")->orWhere('nama', 'like', "%$search%")))
			->orderBy('nama')
			->get(['kode', 'nama', 'bulan', 'check_so']);

		return $this->jsonTrue(['data' => $rows->map(fn($row) => ['kode' => $row->kode, 'nama' => $row->nama, 'bulan' => (int) $row->bulan, 'check_so' => (bool) $row->check_so])->values()]);
	}
}
