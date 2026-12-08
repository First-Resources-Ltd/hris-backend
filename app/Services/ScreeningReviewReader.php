<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The list side of MSS "Candidate Approval", read straight from the talent_recruitment database (same MySQL server as the
 * HR databases). Mirrors InternalScreeningReviewController::index / listItem in api-portal-recruitment, so the app gets the
 * same rows as before. Deciding and the CV stay in the portal (ScreeningReviewController::portal()).
 */
class ScreeningReviewReader
{
	/**
	 * @return array{data: array<int, array<string, mixed>>, counts: array{pending: int, decided: int}, total: int}
	 *   `data` is the requested page, newest first; `total` counts all rows of this status.
	 */
	public function list(string $nik, string $status, int $page, int $limit): array
	{
		$query = $this->mine($nik);
		$status === 'decided' ? $query->where('r.status', '!=', 'pending') : $query->where('r.status', 'pending');
		$total = (clone $query)->count();

		$rows = $query->orderByDesc('r.id')->forPage($page, $limit)->get($this->columns());
		$names = $this->names($rows->pluck('diputuskan_by')->filter()->unique()->values()->all());

		$pending = $this->mine($nik)->where('r.status', 'pending')->count();
		$all = $this->mine($nik)->count();

		return [
			'data' => $rows->map(fn(object $row): array => $this->item($row, $names))->values()->all(),
			'counts' => ['pending' => $pending, 'decided' => $all - $pending],
			'total' => $total,
		];
	}

	/** The reviews this employee is a reviewer of (one reviewer row per review and NIK, so no duplicates). */
	private function mine(string $nik): Builder
	{
		$prefix = resolve('db_prefix');
		$talent = $prefix . resolve('db_talent_recruitment');
		$hrMaster = $prefix . resolve('db_hr_master');
		$hrTrn = $prefix . resolve('db_hr_transaksi');

		return DB::table($talent . 'trn_candidate_screening_review as r')
			->join($talent . 'trn_candidate_screening_reviewer as rv', fn($join) => $join->on('rv.id_review', '=', 'r.id')->where('rv.nik', $nik))
			->leftJoin($talent . 'trn_candidate as c', 'c.kode', '=', 'r.kode_candidate')
			->leftJoin($talent . 'trn_talent_request as t', 't.kode', '=', 'r.kode_talent_request')
			->leftJoin($hrMaster . 'mst_struktur_organisasi_detail as d', 'd.id', '=', 't.id_struktur_organisasi_detail')
			->leftJoin($hrTrn . 'trn_posisi as p', 'p.id', '=', 'd.id_trn_posisi')
			->leftJoin($hrMaster . 'mst_posisi as mp', 'mp.kode', '=', 'p.kode_posisi')
			->leftJoin($hrTrn . 'trn_department as td', 'td.id', '=', 'p.id_trn_department')
			->leftJoin($hrMaster . 'mst_department as md', 'md.kode', '=', 'td.kode_department')
			->leftJoin($hrMaster . 'mst_lokasi as l', 'l.kode', '=', 'td.kode_lokasi');
	}

	/** @return array<int, string> */
	private function columns(): array
	{
		return [
			'r.id', 'r.status', 'r.kode_candidate', 'r.kode_talent_request', 'r.created_at', 'r.diputuskan_by', 'r.diputuskan_at',
			'rv.peran', 'rv.level', 'rv.keputusan', 'c.nama_depan', 'c.nama_belakang', 'c.status_rekrutmen',
			DB::raw("COALESCE(NULLIF(TRIM(d.alias), ''), mp.nama) as posisi_nama"), 'md.nama as department_nama', 'l.nama as lokasi_nama',
		];
	}

	/**
	 * @param array<int, string> $niks
	 * @return array<string, string> nik => name
	 */
	private function names(array $niks): array
	{
		if (!$niks) return [];

		return DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->whereIn('nik', $niks)->pluck('nama', 'nik')->all();
	}

	/**
	 * @param array<string, string> $names
	 * @return array<string, mixed>
	 */
	private function item(object $row, array $names): array
	{
		return [
			'id' => (int) $row->id,
			'status' => $row->status,
			'kode_candidate' => $row->kode_candidate,
			'nama_kandidat' => trim($row->nama_depan . ' ' . $row->nama_belakang),
			'kode_talent_request' => $row->kode_talent_request,
			'posisi' => $row->posisi_nama,
			'department' => $row->department_nama,
			'lokasi' => $row->lokasi_nama,
			'sent_at' => $row->created_at ? date('Y-m-d H:i:s', strtotime($row->created_at)) : null,
			'peran' => $row->peran,
			'level' => (int) $row->level,
			'label' => 'Approval ' . ((int) $row->level === 2 ? 2 : 1),
			'my_keputusan' => $row->keputusan,
			'can_decide' => $row->status === 'pending' && $row->status_rekrutmen === 'in_process' && $row->keputusan === null,
			'diputuskan_by' => $row->diputuskan_by,
			'diputuskan_by_nama' => $names[$row->diputuskan_by] ?? null,
			'diputuskan_at' => $row->diputuskan_at ? date('Y-m-d H:i:s', strtotime($row->diputuskan_at)) : null,
		];
	}
}
