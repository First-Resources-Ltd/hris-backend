<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Facades\DB;

/**
 * "Report To" on the offering letter (spec 2026-11-20-offering-letter-generate-design.md): from the PTK slot, go up the organisation
 * structure (mst_struktur_organisasi_detail.id_so_detail) to the first superior slot whose grade group is E or higher (A lowest …
 * J highest). The PTK slot itself is not counted, so a Manager E1 reports to the next E+ above.
 */
class ReportTo
{
	public const MIN_GROUP = 'E';

	private const MAX_HOPS = 20;

	/** {id, nama, nik} of the Report To slot of a PTK slot (nik = its first current holder, null when vacant), or null. */
	public static function slotFor(?int $ptkSlotId): ?array
	{
		if (!$ptkSlotId) return null;
		$found = self::firstAtOrAbove(self::chainAbove($ptkSlotId));
		if (!$found) return null;
		$holders = OfferingRoles::holdersOf($found['id']);

		return ['id' => $found['id'], 'nama' => $found['nama'], 'nik' => $holders[0] ?? null];
	}

	/**
	 * The first slot of [$chain] (superiors, nearest first; each ['id', 'grup', 'nama']) whose grade group is [$min] or higher, or null.
	 * A slot without a group is passed over.
	 */
	public static function firstAtOrAbove(array $chain, string $min = self::MIN_GROUP): ?array
	{
		foreach ($chain as $slot) {
			$grup = strtoupper(trim((string) ($slot['grup'] ?? '')));
			if ($grup !== '' && strcmp($grup, strtoupper($min)) >= 0) return $slot;
		}

		return null;
	}

	/** The superiors of a slot, nearest first, as ['id', 'grup', 'nama' (alias, else the position name)]. */
	private static function chainAbove(int $slotId): array
	{
		$prefix = resolve('db_prefix');
		$master = $prefix . resolve('db_hr_master');
		$trn = $prefix . resolve('db_hr_transaksi');
		$read = fn(int $id) => DB::table($master . 'mst_struktur_organisasi_detail as d')
			->leftJoin($trn . 'trn_posisi as p', 'p.id', '=', 'd.id_trn_posisi')
			->leftJoin($master . 'mst_posisi as m', 'm.kode', '=', 'p.kode_posisi')
			->where('d.id', $id)
			->first(['d.id', 'd.id_so_detail', 'd.kode_group_tingkat_jabatan', 'd.alias', 'm.nama']);

		$chain = [];
		$seen = [$slotId => true];
		$parent = $read($slotId)?->id_so_detail;
		while ($parent && !isset($seen[$parent]) && count($chain) < self::MAX_HOPS) {
			$seen[$parent] = true;
			$row = $read((int) $parent);
			if (!$row) break;
			$chain[] = ['id' => (int) $row->id, 'grup' => $row->kode_group_tingkat_jabatan, 'nama' => filled($row->alias) ? $row->alias : $row->nama];
			$parent = $row->id_so_detail;
		}

		return $chain;
	}
}
