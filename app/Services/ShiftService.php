<?php

namespace App\Services;

use App\Models\TrnShiftModel;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Shift kerja karyawan (trn_shift → mst_shift → mst_shift_detail per hari).
 *
 * trn_shift bisa punya beberapa baris per karyawan dengan tanggal_awal / tanggal_akhir (mis. setelah mutasi), dan shift
 * yang dipakai adalah yang berlaku pada tanggal yang dicek. Baris tanpa tanggal berlaku kapan saja. Selama kolom itu belum
 * ditambahkan di database (SQL di docs/api/attendance/README.md), semua baris dianggap berlaku dan yang terbaru dipakai.
 *
 * Satu instance menyimpan baris per nik, jadi pakai satu instance untuk banyak tanggal dalam satu request.
 */
class ShiftService
{
	private static ?bool $has_period = null;

	/** nik => baris trn_shift (with shift.shift_detail), terbaru dulu */
	private array $rows = [];

	/** trn_shift sudah punya kolom tanggal_awal / tanggal_akhir. */
	public static function has_period(): bool
	{
		if (self::$has_period === null) {
			try {
				TrnShiftModel::query()->whereNull('tanggal_awal')->whereNull('tanggal_akhir')->limit(1)->get();
				self::$has_period = true;
			} catch (Throwable $e) {
				self::$has_period = false;
			}
		}
		return self::$has_period;
	}

	public function rows(string $nik): Collection
	{
		if (!isset($this->rows[$nik])) {
			$query = TrnShiftModel::with('shift.shift_detail')->where('nik', $nik);
			if (self::has_period()) {
				$query->orderByDesc('tanggal_awal');
			}
			$this->rows[$nik] = $query->orderByDesc('id')->get();
		}
		return $this->rows[$nik];
	}

	/** Baris trn_shift yang berlaku untuk [nik] pada [date], null bila tidak ada. */
	public function shift_on(string $nik, $date): ?TrnShiftModel
	{
		$day = Carbon::parse($date)->format('Y-m-d');
		return $this->rows($nik)->first(function ($row) use ($day) {
			if (!self::has_period()) return true;
			$from = isset($row->tanggal_awal) ? substr($row->tanggal_awal, 0, 10) : null;
			$until = isset($row->tanggal_akhir) ? substr($row->tanggal_akhir, 0, 10) : null;
			return ($from === null || $from <= $day) && ($until === null || $until >= $day);
		});
	}

	/** Jadwal [date] (mst_shift_detail: waktu_masuk / waktu_keluar); null bila tidak ada shift untuk hari itu. */
	public function day(string $nik, $date)
	{
		$name = Carbon::parse($date)->format('l');
		return $this->shift_on($nik, $date)?->shift?->shift_detail?->firstWhere('hari', $name);
	}

	/** Karyawan punya shift sama sekali (untuk pesan "Shift not found"). */
	public function has_shift(string $nik): bool
	{
		return $this->rows($nik)->contains(fn($row) => isset($row->shift));
	}

	/**
	 * Terlambat dan pulang cepat dalam menit terhadap jadwal [day] (dari [day()]): ['late' => int, 'early' => int].
	 * 0 bila tidak ada jadwal atau jam.
	 */
	public static function lateness($day, ?string $time_in, ?string $time_out): array
	{
		$minutes = fn(?string $t) => isset($t) && $t !== '' ? ((int)substr($t, 0, 2)) * 60 + (int)substr($t, 3, 2) : null;
		$in = $minutes($time_in);
		$out = $minutes($time_out);
		$start = $minutes($day?->waktu_masuk);
		$end = $minutes($day?->waktu_keluar);

		return [
			'late' => isset($in, $start) ? max(0, $in - $start) : 0,
			'early' => isset($out, $end) ? max(0, $end - $out) : 0,
		];
	}

	/**
	 * Shift [nik] pada [date] dan jam [time_in] / [time_out] terhadapnya, untuk pengajuan koreksi absen (riwayat karyawan dan approval
	 * atasan): shift "08:00 - 17:00" (null bila libur / tanpa shift), late_minutes, early_minutes. Aturan sama dengan approval yang
	 * menulis Terlambat.
	 */
	public function timing(string $nik, $date, ?string $time_in, ?string $time_out): array
	{
		$day = $this->day($nik, $date);
		$hm = fn($t) => substr((string)$t, 0, 5);
		$x = self::lateness($day, $time_in, $time_out);

		return [
			"shift" => isset($day->waktu_masuk, $day->waktu_keluar) ? $hm($day->waktu_masuk) . " - " . $hm($day->waktu_keluar) : null,
			"late_minutes" => $x['late'],
			"early_minutes" => $x['early'],
		];
	}
}
