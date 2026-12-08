<?php

namespace App\Recruitment\Models\Concerns;

use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Primary key = <KODE_PREFIX> + YYYYMM + 4-digit counter that restarts every month, e.g. ACAND2026100001.
 * The model using it must define a KODE_PREFIX constant and use a string primary key (`kode`, or `id`).
 */
trait GeneratesMonthlyKode
{
	private static int $kodeCounterLength = 4;
	private static int $createAttempts = 3;

	/**
	 * Next kode for this month. Call it inside a transaction: the row lock keeps concurrent callers
	 * from reading the same last kode. createWithKode() does this for you.
	 */
	public static function generateKode(?Carbon $date = null): string
	{
		$key = (new static())->getKeyName();
		$prefix = static::KODE_PREFIX . ($date ?? Carbon::now(resolve('app_timezone')))->format('Ym');

		$lastKode = static::query()
			->where($key, 'like', $prefix . '%')
			->orderByDesc($key)
			->lockForUpdate()
			->value($key);

		$next = $lastKode ? (int) substr($lastKode, strlen($prefix)) + 1 : 1;
		if (strlen((string) $next) > self::$kodeCounterLength) {
			throw new RuntimeException("Kode counter for $prefix is full.");
		}

		return $prefix . str_pad((string) $next, self::$kodeCounterLength, '0', STR_PAD_LEFT);
	}

	/**
	 * Create a record with a freshly generated kode. Retries if two requests race for the same kode
	 * (the primary key rejects the second insert).
	 */
	public static function createWithKode(array $attributes): static
	{
		$key = (new static())->getKeyName();

		for ($attempt = 1; ; $attempt++) {
			try {
				return DB::transaction(fn() => static::create([...$attributes, $key => static::generateKode()]));
			} catch (UniqueConstraintViolationException $e) {
				if ($attempt >= self::$createAttempts) throw $e;
			}
		}
	}
}
