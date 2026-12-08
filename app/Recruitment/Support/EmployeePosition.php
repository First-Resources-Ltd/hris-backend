<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Facades\DB;

/** The position an employee holds today, from the job history (hr_transaksi.trn_riwayat_posisi). */
class EmployeePosition
{
	/** The alias of the structure node held today, else mst_posisi.nama; null when the employee has no position today. */
	public static function of(?string $nik): ?string
	{
		if ($nik === null || $nik === '') return null;

		$prefix = resolve('db_prefix');
		$hrMaster = $prefix . resolve('db_hr_master');
		$hrTrn = $prefix . resolve('db_hr_transaksi');
		$today = now(resolve('app_timezone'))->toDateString();

		return DB::table($hrTrn . 'trn_riwayat_posisi as r')
			->join($hrTrn . 'trn_posisi as p', 'p.id', '=', 'r.id_posisi')
			->join($hrMaster . 'mst_posisi as mp', 'mp.kode', '=', 'p.kode_posisi')
			->where('r.nik', $nik)
			->where('r.tanggal_awal', '<=', $today)
			->where(fn($q) => $q->whereNull('r.tanggal_akhir')->orWhere('r.tanggal_akhir', '>=', $today))
			->orderByDesc('r.tanggal_awal')
			->selectRaw("COALESCE(NULLIF(TRIM((
				SELECT d.alias FROM {$hrTrn}trn_struktur_organisasi so
				JOIN {$hrMaster}mst_struktur_organisasi_detail d ON d.id = so.id_so_detail
				WHERE so.nik = r.nik AND d.id_trn_posisi = p.id
				AND so.start_date <= ? AND (so.end_date IS NULL OR so.end_date > ?)
				ORDER BY so.start_date DESC, so.id DESC LIMIT 1
			)), ''), mp.nama) AS nama", [$today, $today])->value('nama');
	}

	/**
	 * @param list<string> $niks
	 * @return array<string, ?string>
	 */
	public static function ofMany(array $niks): array
	{
		$out = [];
		foreach (array_unique(array_filter($niks)) as $nik) $out[$nik] = self::of($nik);

		return $out;
	}
}
