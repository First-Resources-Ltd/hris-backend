<?php

namespace App\Recruitment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Employees (hr_master.mst_biodata), read-only: a picker for "who is the user / hiring manager". */
class KaryawanController extends BaseController
{
	/**
	 * GET /karyawan/dropdown?search=&limit= — employees who have not resigned (or resign after today), by name. The
	 * list is capped (limit default 100, at most 500) because it grows with the company; search to narrow it.
	 */
	public function dropdown(Request $request)
	{
		$today = now(resolve('app_timezone'))->toDateString();
		$limit = min(max((int) $request->query('limit', 100), 1), 500);

		$rows = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')
			->where(fn($q) => $q->whereNull('tanggal_resign')->orWhere('tanggal_resign', '>', $today))
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q
				->where('nik', 'like', "%$search%")
				->orWhere('nama', 'like', "%$search%")))
			->orderBy('nama')
			->orderBy('nik')
			->limit($limit)
			->get(['nik', 'nama', 'email_kantor']);

		return $this->jsonTrue(['data' => $rows->map(fn($row) => (array) $row)]);
	}
}
