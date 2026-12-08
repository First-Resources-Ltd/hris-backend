<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Models\MstSumberKandidatModel;
use Illuminate\Support\Facades\DB;

/** Master lists the public application form needs, no login. Plain JSON, like the public job vacancies. */
class PublicMasterController extends BaseController
{
	/** The country whose provinces are offered as the applicant's domicile (hr_master.mst_negara.kode of Indonesia). */
	public const DOMICILE_COUNTRY = 'INA';

	/** GET /provinsi — active provinces of Indonesia, by name: [{kode, nama}]. kode is what POST /apply takes as kode_domisili. */
	public function provinsi()
	{
		$rows = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_provinsi')
			->where('kode_negara', self::DOMICILE_COUNTRY)
			->where('aktif', 1)
			->orderBy('nama')
			->get(['kode', 'nama']);

		return $this->exit(['success' => true, 'data' => $rows], 200, false);
	}

	/**
	 * GET /posisi?search=&kode= — the last-position options of the application form (UAT 2026-11-30): active hr_master.mst_posisi
	 * rows whose name contains the text, by name, at most 30: [{kode, nama}]. kode= returns that one row (to show a saved choice).
	 * kode is what POST /apply takes as kode_posisi; a position not in the list is typed as posisi_pengalaman ("Others").
	 */
	public function posisi(\Illuminate\Http\Request $request)
	{
		$search = trim((string) $request->query('search'));
		$kode = trim((string) $request->query('kode'));
		$rows = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_posisi')
			->where('aktif', 1)
			->when($kode !== '', fn($q) => $q->where('kode', $kode))
			->when($kode === '' && $search !== '', fn($q) => $q->where('nama', 'like', '%' . addcslashes($search, '%_\\') . '%'))
			->orderBy('nama')->limit(30)
			->get(['kode', 'nama']);

		return $this->exit(['success' => true, 'data' => $rows], 200, false);
	}

	/**
	 * GET /source-info — the "how did you hear about us" options of the application form: active sources HR switched on for the
	 * portal (mst_sumber_kandidat.tampil_di_portal), by urutan then name: [{kode, nama}]. kode is what POST /apply takes as kode_sumber_kandidat.
	 */
	public function sourceInfo()
	{
		$rows = MstSumberKandidatModel::query()
			->where('aktif', true)->where('tampil_di_portal', true)
			->orderBy('urutan')->orderBy('nama')
			->get(['kode', 'nama']);

		return $this->exit(['success' => true, 'data' => $rows], 200, false);
	}
}
