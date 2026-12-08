<?php

namespace App\Recruitment\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Org-structure slots (hr_master.mst_struktur_organisasi_detail): the position a PTK asks for. A slot's name is its
 * alias, else the name of its position (trn_posisi -> mst_posisi); it also shows its department and structure.
 */
class OrgSlots
{
	/** Slots with {id, nama, posisi, department, struktur, end_date, budget}; budget is the number of seats. */
	public static function query(): Builder
	{
		$prefix = resolve('db_prefix');
		$hrMaster = $prefix . resolve('db_hr_master');
		$hrTrn = $prefix . resolve('db_hr_transaksi');

		return DB::table($hrMaster . 'mst_struktur_organisasi_detail as d')
			->leftJoin($hrTrn . 'trn_posisi as p', 'p.id', '=', 'd.id_trn_posisi')
			->leftJoin($hrMaster . 'mst_posisi as mp', 'mp.kode', '=', 'p.kode_posisi')
			->leftJoin($hrTrn . 'trn_department as td', 'td.id', '=', 'p.id_trn_department')
			->leftJoin($hrMaster . 'mst_department as md', 'md.kode', '=', 'td.kode_department')
			->leftJoin($hrMaster . 'mst_struktur_organisasi as so', 'so.id', '=', 'd.id_so')
			->select([
				'd.id',
				DB::raw("COALESCE(NULLIF(d.alias, ''), mp.nama) as nama"),
				'mp.nama as posisi',
				'md.nama as department',
				'so.nama as struktur',
				'd.end_date',
				'd.budget',
			]);
	}

	/** Narrows query() to slots whose name, position or department matches. */
	public static function search(Builder $query, string $search): Builder
	{
		return $query->where(fn($q) => $q
			->where('d.alias', 'like', "%$search%")
			->orWhere('mp.nama', 'like', "%$search%")
			->orWhere('md.nama', 'like', "%$search%"));
	}

	/** Slots by id. */
	public static function find(array $ids): Collection
	{
		return $ids ? self::query()->whereIn('d.id', array_unique($ids))->get()->keyBy('id') : collect();
	}

	/** The slot a PTK asks for, or null. */
	public static function ofTalentRequest(?string $kode): ?int
	{
		if (!$kode) return null;

		$id = DB::table(TalentRequest::table())
			->where('kode', $kode)->value('id_struktur_organisasi_detail');

		return $id ? (int) $id : null;
	}

	/**
	 * The names a PTK shows for its slot: the position (alias, else mst_posisi.nama) and the organization (the department),
	 * cut to the 100 characters of trn_talent_pool. Null when the PTK has no slot or either name is empty.
	 *
	 * @return array{nama_jabatan_ptk: string, nama_organisasi_ptk: string}|null
	 */
	public static function namesForTalentRequest(?string $kode): ?array
	{
		$id = self::ofTalentRequest($kode);
		$slot = $id ? self::find([$id])->get($id) : null;
		$position = trim((string) ($slot->nama ?? ''));
		$organization = trim((string) ($slot->department ?? ''));
		if ($position === '' || $organization === '') return null;

		return ['nama_jabatan_ptk' => mb_substr($position, 0, 100), 'nama_organisasi_ptk' => mb_substr($organization, 0, 100)];
	}
}
