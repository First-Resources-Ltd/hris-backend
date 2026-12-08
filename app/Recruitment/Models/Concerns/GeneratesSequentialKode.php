<?php

namespace App\Recruitment\Models\Concerns;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Primary key `kode` = <KODE_PREFIX> + the highest number so far + 1, padded to 3 digits (e.g. RTP001; RTP1000 follows RTP999).
 * The model using it must define a KODE_PREFIX constant and use the string primary key `kode`. Same scheme as mst_lab.
 */
trait GeneratesSequentialKode
{
	private static int $kodePadding = 3;
	private static int $createAttempts = 3;

	/**
	 * The next kode. Call it inside a transaction: the rows read are locked so two requests cannot get the same kode.
	 * createWithKode() does this for you.
	 */
	public static function nextKode(): string
	{
		$prefix = static::KODE_PREFIX;
		$last = (int) static::query()
			->where('kode', 'like', $prefix . '%')
			->lockForUpdate()
			->max(DB::raw('CAST(SUBSTRING(kode, ' . (strlen($prefix) + 1) . ') AS UNSIGNED)'));

		return $prefix . str_pad((string) ($last + 1), self::$kodePadding, '0', STR_PAD_LEFT);
	}

	/** Create a row with a fresh kode, retrying if two requests race for the same one (the primary key rejects the second). */
	public static function createWithKode(array $attributes): static
	{
		for ($attempt = 1; ; $attempt++) {
			try {
				return DB::transaction(fn() => static::create([...$attributes, 'kode' => static::nextKode()]));
			} catch (UniqueConstraintViolationException $e) {
				if ($attempt >= self::$createAttempts) throw $e;
			}
		}
	}
}
