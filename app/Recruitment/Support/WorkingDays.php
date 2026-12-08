<?php

namespace App\Recruitment\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Working days for the recruitment lead time: the days of the location's shift (ess_master mst_shift + mst_shift_detail, a day
 * with a start time), Monday to Friday when the location has no shift, never a holiday (hr_transaksi trn_hari_libur).
 */
class WorkingDays
{
	private const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

	/** @var array<string, string[]> working day names per location */
	private static array $days = [];

	/** @var array<string, true>|null */
	private static ?array $holidays = null;

	/** Working days after $from up to and including $to (the same day is 0). */
	public static function between(string $from, string $to, ?string $lokasi): int
	{
		$days = self::daysOf($lokasi);
		$holidays = self::holidays();
		$count = 0;
		for ($d = CarbonImmutable::parse($from)->addDay(), $end = CarbonImmutable::parse($to); $d <= $end; $d = $d->addDay()) {
			if (in_array($d->englishDayOfWeek, $days, true) && !isset($holidays[$d->toDateString()])) $count++;
		}

		return $count;
	}

	/** @return string[] */
	private static function daysOf(?string $lokasi): array
	{
		$key = (string) $lokasi;
		if (isset(self::$days[$key])) return self::$days[$key];

		$mst = resolve('db_prefix') . resolve('db_ess_mst');
		$shift = $lokasi ? DB::table($mst . 'mst_shift')->where('kode_lokasi', $lokasi)->orderBy('kode')->value('kode') : null;
		$days = $shift ? DB::table($mst . 'mst_shift_detail')->where('kode_shift', $shift)->whereNotNull('waktu_masuk')->pluck('hari')->all() : [];

		return self::$days[$key] = $days ?: self::WEEKDAYS;
	}

	/** @return array<string, true> */
	private static function holidays(): array
	{
		return self::$holidays ??= DB::table(resolve('db_prefix') . resolve('db_hr_transaksi') . 'trn_hari_libur')
			->pluck('date')->mapWithKeys(fn($d) => [substr((string) $d, 0, 10) => true])->all();
	}
}
