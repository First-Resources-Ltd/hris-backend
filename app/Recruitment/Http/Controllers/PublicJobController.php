<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Support\TalentRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The job vacancies of the public career site (web-career), no login. Only what may be published: a posted vacancy whose
 * PTK is not confidential and may be advertised openly; never the recruiter, the requester, the approvers or the counts.
 * Answers plain JSON (not encrypted): the content is public anyway, so the site needs no APP_SALT.
 */
class PublicJobController extends BaseController
{
	/**
	 * GET /jobs — the vacancies open today (posted, not cancelled, today inside tanggal_aktif..tanggal_nonaktif), newest
	 * first. Not paginated: the site shows, searches and counts the whole list itself.
	 */
	public function index()
	{
		$today = now(resolve('app_timezone'))->toDateString();
		$rows = $this->query()
			->whereNull('r.canceled_at')
			->where('v.tanggal_aktif', '<=', $today)
			->where('v.tanggal_nonaktif', '>=', $today)
			->orderByDesc('v.posted_at')->orderByDesc('v.id')
			->get();

		return $this->exit(['success' => true, 'data' => $this->rows($rows)], 200, false);
	}

	/**
	 * GET /jobs/{jobId} — one vacancy, also after it closed (aktif false), so a shared link can say it is closed.
	 * 404 when unknown, not posted, confidential or not to be advertised.
	 */
	public function show(string $jobId)
	{
		$row = $this->query()->where('v.job_id', $jobId)->first();
		if (!$row) return $this->exit(['success' => false, 'message' => 'Job not found.'], 404, false);

		return $this->exit(['success' => true, 'data' => $this->rows(collect([$row]))[0]], 200, false);
	}

	/** Posted vacancies that may be published, with the public columns only. kt city, pv province of the location. */
	private function query(): Builder
	{
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');

		return TalentRequest::query()
			->leftJoin($hrMaster . 'mst_kota as kt', 'kt.kode', '=', 'l.kode_kota')
			->leftJoin($hrMaster . 'mst_provinsi as pv', 'pv.kode', '=', 'kt.kode_provinsi')
			->whereNotNull('v.posted_at')
			->where('r.is_rahasia', 0)
			->where('r.is_diiklankan', 1)
			->selectRaw('v.id, v.job_id, r.kode, r.canceled_at, r.closed_at, r.jumlah_kebutuhan, r.kode_tipe_karyawan, tk.nama AS tipe_karyawan_nama, r.durasi_bulan,'
				. " mp.kode AS posisi_kode, COALESCE(NULLIF(TRIM(d.alias), ''), mp.nama) AS posisi_nama, md.kode AS department_kode, md.nama AS department_nama,"
				. ' l.kode AS lokasi_kode, l.nama AS lokasi_nama, lg.kode AS lokasi_grup_kode, lg.nama AS lokasi_grup_nama,'
				. ' kt.kode AS kota_kode, kt.nama AS kota_nama, pv.kode AS provinsi_kode, pv.nama AS provinsi_nama,'
				. ' v.kode_perusahaan, vp.nama AS perusahaan_nama, vg.kode AS grup_bisnis_kode, vg.nama AS grup_bisnis_nama,'
				. ' vu.kode AS unit_bisnis_kode, vu.nama AS unit_bisnis_nama, v.deskripsi, v.tanggal_aktif, v.tanggal_nonaktif, v.posted_at,'
				. ' r.pendidikan_minimum, r.jurusan, r.pengalaman_minimum_tahun, r.kompetensi_wajib, r.kompetensi_tambahan');
	}

	/** The public shape of the rows, with each PTK's languages. */
	private function rows($rows): array
	{
		$languages = DB::table(TalentRequest::table() . '_bahasa')
			->whereIn('kode_talent_request', $rows->pluck('kode')->all())
			->orderBy('id')
			->get(['kode_talent_request', 'bahasa', 'level_tertulis', 'level_lisan'])
			->groupBy('kode_talent_request');
		$pick = fn($kode, $nama) => $kode === null ? null : ['kode' => $kode, 'nama' => $nama];

		return $rows->map(fn($row) => [
			'job_id' => $row->job_id,
			'kode_talent_request' => $row->kode,
			'posisi' => $pick($row->posisi_kode, $row->posisi_nama),
			'department' => $pick($row->department_kode, $row->department_nama),
			'lokasi' => $row->lokasi_kode === null ? null : [...$pick($row->lokasi_kode, $row->lokasi_nama), 'grup' => $pick($row->lokasi_grup_kode, $row->lokasi_grup_nama),
				'kota' => $pick($row->kota_kode, $row->kota_nama), 'provinsi' => $pick($row->provinsi_kode, $row->provinsi_nama)],
			'perusahaan' => $pick($row->kode_perusahaan, $row->perusahaan_nama),
			'group_company' => $pick($row->grup_bisnis_kode, $row->grup_bisnis_nama),
			'business_unit' => $pick($row->unit_bisnis_kode, $row->unit_bisnis_nama),
			'tipe_karyawan' => $pick($row->kode_tipe_karyawan, $row->tipe_karyawan_nama),
			'durasi_bulan' => $row->durasi_bulan === null ? null : (int) $row->durasi_bulan,
			'jumlah_kebutuhan' => (int) $row->jumlah_kebutuhan,
			'tanggal_posting' => TalentRequest::postingDate($row),
			'tanggal_nonaktif' => $row->tanggal_nonaktif,
			'aktif' => TalentRequest::isActive($row),
			'deskripsi' => $row->deskripsi,
			'kualifikasi' => [
				'pendidikan_minimum' => $row->pendidikan_minimum,
				'jurusan' => $row->jurusan,
				'pengalaman_minimum_tahun' => $row->pengalaman_minimum_tahun === null ? null : (float) $row->pengalaman_minimum_tahun,
				'kompetensi_wajib' => $row->kompetensi_wajib,
				'kompetensi_tambahan' => $row->kompetensi_tambahan,
				'bahasa' => ($languages[$row->kode] ?? collect())->map(fn($l) => ['bahasa' => $l->bahasa, 'level_tertulis' => $l->level_tertulis, 'level_lisan' => $l->level_lisan])->values()->all(),
			],
		])->values()->all();
	}
}
