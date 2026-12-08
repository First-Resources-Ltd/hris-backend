<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnBatasPlafonCutiModel;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Jatah cuti per periode plafon (trn_plafon_cuti). Periode (id, date, exp_date) tetap dari trn_plafon_cuti, tetapi
 * jumlah harinya dihitung dari regulasi perusahaan (trn_batas_plafon_cuti + detail), sama seperti generate_cuti di HRIS:
 * regulasi terbaru yang tanggal_awal-nya <= tanggal periode, lalu detail sesuai grup tingkat jabatan dan masa kerja.
 */
class CutiPlafonService
{
	/**
	 * Jatah cuti tiap periode di [plafon_cuti] (Collection PlafonCutiModel milik [nik]), keyed by id plafon.
	 */
	public function amounts(string $nik, Collection $plafon_cuti): Collection
	{
		if ($plafon_cuti->isEmpty()) {
			return collect();
		}

		$biodata = BiodataModel::with([
			'riwayat_tingkat_jabatan.tingkat_jabatan',
			'riwayat_detail_perusahaan.detail_perusahaan',
		])->where('nik', $nik)->first();

		$grup = $biodata?->riwayat_tingkat_jabatan?->tingkat_jabatan?->kode_grup_tingkat_jabatan;
		$kode_perusahaan = $biodata?->riwayat_detail_perusahaan?->detail_perusahaan?->kode_perusahaan;

		// semua versi regulasi perusahaan karyawan, yang paling baru dibuat lebih dulu
		$regulasi = isset($kode_perusahaan)
			? TrnBatasPlafonCutiModel::with('detail')->where('kode_perusahaan', $kode_perusahaan)->orderByDesc('id')->get()
			: collect();

		return $plafon_cuti->mapWithKeys(function ($item) use ($biodata, $grup, $regulasi) {
			// grup tingkat jabatan, tanggal bergabung, atau tanggal periode tidak diketahui: pakai jumlah yang sudah di-generate HRIS
			if (!isset($grup) || !isset($biodata->tanggal_bergabung) || !isset($item->date)) {
				return [$item->id => (int)$item->amount];
			}

			return [$item->id => $this->hitung($regulasi, $grup, Carbon::parse($biodata->tanggal_bergabung)->startOfDay(), Carbon::parse($item->date)->startOfDay())];
		});
	}

	private function hitung(Collection $regulasi, string $grup, Carbon $tanggal_bergabung, Carbon $tanggal_mulai): int
	{
		$tahun_jatah = $tanggal_mulai->year - 1;
		if ($tanggal_bergabung->year > $tahun_jatah) {
			return 0;
		}
		$masa_kerja = $tanggal_bergabung->diff($tanggal_mulai)->y;

		$berlaku = $regulasi->first(fn($item) => Carbon::parse($item->tanggal_awal)->startOfDay()->lte($tanggal_mulai));
		$tingkat = $berlaku?->detail->where('kode_grup_tingkat_jabatan', $grup)->where('length_of_service', '<=', $masa_kerja)->sortByDesc('length_of_service')->first();
		$hak_cuti = isset($tingkat) ? (int)$tingkat->batas_plafon : null;

		// belum ada regulasi yang cocok: A-B 12 hari, selain itu 12/15/18 hari sesuai masa kerja
		if (!isset($hak_cuti)) {
			if (in_array($grup, ['A', 'B'])) {
				$hak_cuti = 12;
			} else if ($tanggal_bergabung->copy()->addYears(10)->lt($tanggal_mulai)) {
				$hak_cuti = 18;
			} else if ($tanggal_bergabung->copy()->addYears(5)->lt($tanggal_mulai)) {
				$hak_cuti = 15;
			} else {
				$hak_cuti = 12;
			}
		}

		// tahun masuk: prorata per bulan, bulan masuk dihitung jika masuk tanggal 15 ke bawah
		if ($tanggal_bergabung->year === $tahun_jatah) {
			$bulan = 12 - $tanggal_bergabung->month + ($tanggal_bergabung->day <= 15 ? 1 : 0);
			return max(0, (int)round($hak_cuti * $bulan / 12));
		}

		return $hak_cuti;
	}
}
