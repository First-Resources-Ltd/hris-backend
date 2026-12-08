<?php

namespace App\Recruitment\Support;

/** A whole number in Indonesian words ("tiga puluh"), for the notice days of the PKWTT letter. */
class Terbilang
{
	private const UNITS = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

	public static function of(int $number): string
	{
		if ($number < 0) return 'minus ' . self::of(-$number);
		if ($number === 0) return 'nol';

		return trim(self::words($number));
	}

	private static function words(int $n): string
	{
		return match (true) {
			$n < 12 => self::UNITS[$n],
			$n < 20 => self::UNITS[$n - 10] . ' belas',
			$n < 100 => self::UNITS[intdiv($n, 10)] . ' puluh ' . self::words($n % 10),
			$n < 200 => 'seratus ' . self::words($n - 100),
			$n < 1000 => self::UNITS[intdiv($n, 100)] . ' ratus ' . self::words($n % 100),
			$n < 2000 => 'seribu ' . self::words($n - 1000),
			$n < 1000000 => self::words(intdiv($n, 1000)) . ' ribu ' . self::words($n % 1000),
			default => self::words(intdiv($n, 1000000)) . ' juta ' . self::words($n % 1000000),
		};
	}
}
