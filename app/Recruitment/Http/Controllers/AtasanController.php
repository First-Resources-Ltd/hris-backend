<?php

namespace App\Recruitment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The superiors of an employee (hr_master.mst_biodata), the candidates for an approval. Read-only. */
class AtasanController extends BaseController
{
	/**
	 * GET /atasan/dropdown?nik= — superior 1 and 2 of the NIK (default: the logged-in one), by level. An empty
	 * superior and one who has resigned are left out; the level stays the superior's number.
	 */
	public function dropdown(Request $request)
	{
		$nik = (string) ($request->query('nik') ?: $this->nik($request));
		$biodata = resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata';

		$employee = DB::table($biodata)->where('nik', $nik)->first(['nik_superior_01', 'nik_superior_02']);
		if (!$employee) return $this->jsonFalse('Employee not found.', 404);

		$today = now(resolve('app_timezone'))->toDateString();
		$rows = [];
		foreach ([1 => $employee->nik_superior_01, 2 => $employee->nik_superior_02] as $level => $superior) {
			if (!$superior) continue;

			$person = DB::table($biodata)->where('nik', $superior)->first(['nik', 'nama', 'tanggal_resign']);
			if (!$person || ($person->tanggal_resign !== null && $person->tanggal_resign <= $today)) continue;

			$rows[] = ['level' => $level, 'nik' => $person->nik, 'nama' => $person->nama];
		}

		return $this->jsonTrue(['data' => $rows]);
	}
}
