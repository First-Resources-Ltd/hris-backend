<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Facades\DB;

/**
 * The chain of slots above a person in the org structure. A slot (hr_master.mst_struktur_organisasi_detail) points to
 * its parent slot in id_so_detail; a person sits in a slot through hr_transaksi.trn_struktur_organisasi, where the same
 * column name id_so_detail means the slot the NIK is assigned to.
 */
class OrgChain
{
	/** Highest level a caller may ask for. */
	public const MAX_LEVEL = 5;

	/**
	 * The slots above $slot as [level => slot id], level 1 being its parent. Stops at the top of the tree, at a slot
	 * missing from $parentOf, or when the chain loops. $parentOf maps slot id => parent slot id (or null).
	 */
	public static function climb(array $parentOf, int $slot, int $levels): array
	{
		$chain = [];
		$seen = [$slot => true];
		for ($level = 1; $level <= $levels; $level++) {
			$parent = $parentOf[$slot] ?? null;
			if (!$parent || isset($seen[$parent])) break;

			$chain[$level] = $slot = (int) $parent;
			$seen[$slot] = true;
		}

		return $chain;
	}

	/** Every slot's parent: slot id => parent slot id (or null). Small table, so it is read whole. */
	public static function parentMap(): array
	{
		return DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_struktur_organisasi_detail')
			->pluck('id_so_detail', 'id')->all();
	}

	/** The slots a NIK holds today. */
	public static function slotsOf(string $nik): array
	{
		return self::assignments()->where('t.nik', $nik)->orderBy('t.id_so_detail')->pluck('t.id_so_detail')->map(fn($id) => (int) $id)->all();
	}

	/** Current holders of the given slots as [{slot, nik}]. */
	public static function holdersOf(array $slotIds): array
	{
		if (!$slotIds) return [];

		return self::assignments()->whereIn('t.id_so_detail', $slotIds)->orderBy('t.nik')
			->get(['t.id_so_detail as slot', 't.nik'])->map(fn($row) => ['slot' => (int) $row->slot, 'nik' => $row->nik])->all();
	}

	/** Assignments that have started and not ended (alias t), the same rule as OfferingRoles. */
	private static function assignments()
	{
		$today = now(resolve('app_timezone'))->toDateString();

		return DB::table(resolve('db_prefix') . resolve('db_hr_transaksi') . 'trn_struktur_organisasi as t')
			->where('t.start_date', '<=', $today)
			->where(fn($q) => $q->whereNull('t.end_date')->orWhere('t.end_date', '>', $today));
	}
}
