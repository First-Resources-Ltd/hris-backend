<?php

namespace App\Recruitment\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who may draft (C&B/Payroll) and approve (VP HR) offering proposals, from the organisation structure: a NIK holds a
 * position when hr_transaksi.trn_struktur_organisasi has a row for it that has started and not ended (the same rule as
 * talentRequestApprovers in api-employee-self-service). Configured in config/recruitment.php.
 *
 * TODO: while a setting is empty its check is skipped and any HR login passes. Fill both in once HR confirms the ids.
 */
class OfferingRoles
{
	/** Current members of the C&B/Payroll department may draft, edit and submit versions and record the call. */
	public static function isCnb(?string $nik): bool
	{
		$soId = config('recruitment.cnb_so_id');
		if (!$soId) return true;

		return $nik !== null && self::holders()->where('d.id_so', $soId)->where('t.nik', $nik)->exists();
	}

	/** The current VP HR may approve, revise or reject a version. */
	public static function isVpHr(?string $nik): bool
	{
		$soDetailId = self::vpHrSlot();
		if (!$soDetailId) return true;

		return $nik !== null && self::holders()->where('d.id', $soDetailId)->where('t.nik', $nik)->exists();
	}

	/**
	 * The slot of the VP HR (mst_struktur_organisasi_detail.id), looked up by its position (config recruitment.vp_hr_kode_posisi)
	 * among the slots that have not ended; null when the structure has none.
	 */
	public static function vpHrSlot(): ?int
	{
		$kode = config('recruitment.vp_hr_kode_posisi');
		if (!$kode) return null;
		$prefix = resolve('db_prefix');
		$today = now(resolve('app_timezone'))->toDateString();

		$id = DB::table($prefix . resolve('db_hr_master') . 'mst_struktur_organisasi_detail as d')
			->join($prefix . resolve('db_hr_transaksi') . 'trn_posisi as p', 'p.id', '=', 'd.id_trn_posisi')
			->where('p.kode_posisi', $kode)
			->where(fn($q) => $q->whereNull('d.end_date')->orWhere('d.end_date', '>=', $today))
			->orderBy('d.id')->value('d.id');

		return $id !== null ? (int) $id : null;
	}

	/** Only the current Talent Management Manager may post a vacancy to the web portal or edit a posted one. No holder = nobody. */
	public static function isTalentManagementManager(?string $nik): bool
	{
		return $nik !== null && self::holders()->where('d.id', config('recruitment.posting_so_detail_id'))->where('t.nik', $nik)->exists();
	}

	/**
	 * Current holders of the recruitment tree (recruiter_root_so_detail_id and the slots below it) as [{nik, nama}], by name. $search
	 * matches the NIK or the name. Only these may be assigned to a PTK.
	 *
	 * @return array<int, array{nik: string, nama: ?string}>
	 */
	public static function recruiters(?string $search = null, int $limit = 50): array
	{
		$prefix = resolve('db_prefix');

		return self::recruiterHolders()
			->join($prefix . resolve('db_hr_master') . 'mst_biodata as b', 'b.nik', '=', 't.nik')
			->when($search, fn($q) => $q->where(fn($q) => $q->where('t.nik', 'like', "%$search%")->orWhere('b.nama', 'like', "%$search%")))
			->distinct()->orderBy('b.nama')->orderBy('t.nik')->limit($limit)
			->get(['t.nik', 'b.nama'])->map(fn($row) => ['nik' => (string) $row->nik, 'nama' => $row->nama])->all();
	}

	/** True when the NIK currently holds a slot of the recruitment tree. */
	public static function isRecruiter(string $nik): bool
	{
		return self::recruiterHolders()->where('t.nik', $nik)->exists();
	}

	/**
	 * Holders of the recruitment tree (alias t = assignment, d = position): the slot recruiter_root_so_detail_id and every slot
	 * below it that has not ended. No setting matches nobody.
	 */
	private static function recruiterHolders(): Builder
	{
		$root = (int) config('recruitment.recruiter_root_so_detail_id');
		$today = now(resolve('app_timezone'))->toDateString();

		return self::holders()
			->whereIn('d.id', $root ? self::subtreeOf($root) : [])
			->where(fn($q) => $q->whereNull('d.end_date')->orWhere('d.end_date', '>=', $today));
	}

	/** $root and the ids of all slots below it (children point to their parent in id_so_detail), safe against loops. */
	private static function subtreeOf(int $root): array
	{
		$children = [];
		foreach (OrgChain::parentMap() as $id => $parent) {
			if ($parent) $children[(int) $parent][] = (int) $id;
		}

		$found = [$root => true];
		$queue = [$root];
		while ($queue) {
			foreach ($children[array_shift($queue)] ?? [] as $child) {
				if (isset($found[$child])) continue;
				$found[$child] = true;
				$queue[] = $child;
			}
		}

		return array_keys($found);
	}

	/** NIKs currently holding the given position (mst_struktur_organisasi_detail.id), by NIK. */
	public static function holdersOf(int $soDetailId): array
	{
		return self::holders()->where('d.id', $soDetailId)->orderBy('t.nik')->pluck('t.nik')->all();
	}

	/** Name of a slot of the organisation structure: its alias, else the name of its position (mst_posisi), or null. */
	public static function positionNameOfSlot(?int $soDetailId): ?string
	{
		if (!$soDetailId) return null;
		$prefix = resolve('db_prefix');

		return DB::table($prefix . resolve('db_hr_master') . 'mst_struktur_organisasi_detail as d')
			->join($prefix . resolve('db_hr_transaksi') . 'trn_posisi as p', 'p.id', '=', 'd.id_trn_posisi')
			->join($prefix . resolve('db_hr_master') . 'mst_posisi as m', 'm.kode', '=', 'p.kode_posisi')
			->where('d.id', $soDetailId)
			->selectRaw("COALESCE(NULLIF(TRIM(d.alias), ''), m.nama) AS nama")->value('nama');
	}

	/** The alias of a slot, only when the slot is of that position (mst_posisi.kode); null when it has none or is another position. */
	public static function aliasOfSlot(?int $soDetailId, ?string $kodePosisi): ?string
	{
		if (!$soDetailId || !$kodePosisi) return null;
		$prefix = resolve('db_prefix');

		$alias = DB::table($prefix . resolve('db_hr_master') . 'mst_struktur_organisasi_detail as d')
			->join($prefix . resolve('db_hr_transaksi') . 'trn_posisi as p', 'p.id', '=', 'd.id_trn_posisi')
			->where('d.id', $soDetailId)->where('p.kode_posisi', $kodePosisi)->value('d.alias');

		return trim((string) $alias) !== '' ? trim($alias) : null;
	}

	/** Name of the position a NIK currently holds (the lowest slot id if several), or null. */
	public static function positionNameOfNik(string $nik): ?string
	{
		$slot = self::holders()->where('t.nik', $nik)->orderBy('d.id')->value('d.id');

		return self::positionNameOfSlot($slot);
	}

	/** Current position holders joined to their position (alias d) and assignment (alias t). */
	private static function holders()
	{
		$prefix = resolve('db_prefix');
		$today = now(resolve('app_timezone'))->toDateString();

		return DB::table($prefix . resolve('db_hr_transaksi') . 'trn_struktur_organisasi as t')
			->join($prefix . resolve('db_hr_master') . 'mst_struktur_organisasi_detail as d', 'd.id', '=', 't.id_so_detail')
			->where('t.start_date', '<=', $today)
			->where(fn($q) => $q->whereNull('t.end_date')->orWhere('t.end_date', '>', $today));
	}
}
