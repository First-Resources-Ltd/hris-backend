<?php

namespace App\Recruitment\Models;

use App\Recruitment\Models\Concerns\GeneratesMonthlyKode;

/**
 * Table trn_talent_request (PTK) in the talent_recruitment database. Created here (POST /talent-requests); approved and
 * cancelled in api-employee-self-service. kode: PTK + YYYYMM + 4-digit monthly counter, insert with createWithKode().
 * Reads go through App\Recruitment\Support\TalentRequest.
 */
class TrnTalentRequestModel extends ParentModel
{
	use GeneratesMonthlyKode;

	public const KODE_PREFIX = 'PTK';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'kode', 'id_struktur_organisasi_detail', 'kode_recruitment_template', 'kode_perusahaan', 'tanggal_dibutuhkan', 'kategori_kebutuhan', 'alasan_permohonan', 'jumlah_kebutuhan', 'jumlah_approver',
		'kode_tipe_karyawan', 'durasi_bulan', 'alasan_kebutuhan', 'nik_digantikan', 'keterangan_penggantian', 'tanggal_terakhir_bekerja',
		'is_dianggarkan', 'is_rahasia', 'is_diiklankan', 'deskripsi_pekerjaan', 'kompetensi_wajib', 'kompetensi_tambahan',
		'od_status', 'od_at', 'od_by', 'od_catatan',
		'pendidikan_minimum', 'jurusan', 'pengalaman_minimum_tahun', 'status_pernikahan', 'usia_min', 'usia_maks',
		'preferensi_industri', 'preferensi_wilayah', 'preferensi_perusahaan_universitas', 'informasi_lain',
		'aktif', 'canceled_by', 'canceled_at', 'kode_alasan_cancel', 'catatan_cancel', 'closed_at', 'created_by', 'updated_by',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_talent_request';
	}

	/** A change the career site shows: refresh its cache (App\Recruitment\Support\CareerSite). */
	protected static function booted(): void
	{
		static::saved(function (self $row) {
			if ($row->wasRecentlyCreated || $row->wasChanged(['canceled_at', 'closed_at', 'aktif', 'is_rahasia', 'is_diiklankan'])) \App\Recruitment\Support\CareerSite::refresh();
		});
	}
}
