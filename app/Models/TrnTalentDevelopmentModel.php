<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnTalentDevelopmentModel extends ParentModel
{
	protected $keyType = 'string';
	public $incrementing = false;
	protected $casts = [
		'leader_job' => 'object',
		'staff_job' => 'object',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_talent_development';
	}

	public function leader(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'nik_leader', 'nik');
	}

	public function staff(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'nik_staff', 'nik');
	}

	public function tdTargets(): HasMany
	{
		return $this->hasMany(TrnTalentDevelopmentTargetModel::class, 'talent_development_id', 'id');
	}

	public function penilaian(): HasMany
	{
		return $this->hasMany('App\Models\TrnPenilaianModel', 'talent_development_id', 'id');
	}

	/**
	 * Adds `leader_job` and `staff_job` (JSON) to the same query: the job history of the leader/staff
	 * as of the date the talent development was registered (created_at). Own copy of the
	 * logic, independent from the Idp model. Usage: TalentDevelopmentModel::withJobAtRegistration()->...
	 */
	public function scopeWithJobAtRegistration($query)
	{
		$table = \Illuminate\Support\Str::afterLast($this->getTable(), '.');

		$query->addSelect($table . '.*');
		$query->selectRaw('(' . self::job_at_registration_sql($table . '.nik_leader', $table . '.created_at') . ') AS leader_job');
		$query->selectRaw('(' . self::job_at_registration_sql($table . '.nik_staff', $table . '.created_at') . ') AS staff_job');

		return $query;
	}

	/**
	 * Subquery returning the job (as JSON) of $nik_column as of $date_column. The job history is split
	 * over 4 riwayat tables, so per table the record whose tanggal_awal/tanggal_akhir covers the date
	 * is picked (falling back to the person's first record).
	 */
	private static function job_at_registration_sql($nik_column, $date_column)
	{
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$date = "DATE({$date_column})";

		$active = function ($table, $alias) use ($hr_trn, $nik_column, $date) {
			return "LEFT JOIN {$hr_trn}{$table} {$alias} ON {$alias}.id = COALESCE(
                (SELECT x.id FROM {$hr_trn}{$table} x WHERE x.nik = {$nik_column} AND x.tanggal_awal <= {$date}
                    AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir = '0000-00-00' OR x.tanggal_akhir >= {$date})
                    ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1),
                (SELECT x.id FROM {$hr_trn}{$table} x WHERE x.nik = {$nik_column} ORDER BY x.tanggal_awal, x.id LIMIT 1)
            )";
		};

		return "SELECT JSON_OBJECT(
                'nik', {$nik_column},
                'nama', (SELECT b.nama FROM {$hr_mst}mst_biodata b WHERE b.nik = {$nik_column} LIMIT 1),
                'nama_jabatan', mp.nama,
                'kode_lokasi', td.kode_lokasi,
                'nama_lokasi', lok.nama,
                'id_riwayat_posisi', rp.id,
                'id_riwayat_tingkat_jabatan', rtj.id,
                'kode_tingkat_jabatan', rtj.kode_tingkat_jabatan,
                'id_riwayat_tipe_karyawan', rtk.id,
                'kode_tipe_karyawan', rtk.kode_tipe_karyawan,
                'id_riwayat_detail_perusahaan', rdp.id,
                'id_detail_perusahaan', rdp.id_detail_perusahaan
            )
            FROM (SELECT 1) dummy
            " . $active('trn_riwayat_posisi', 'rp') . "
            LEFT JOIN {$hr_trn}trn_posisi tp ON tp.id = rp.id_posisi
            LEFT JOIN {$hr_mst}mst_posisi mp ON mp.kode = tp.kode_posisi
            LEFT JOIN {$hr_trn}trn_department td ON td.id = tp.id_trn_department
            LEFT JOIN {$hr_mst}mst_lokasi lok ON lok.kode = td.kode_lokasi
            " . $active('trn_riwayat_tingkat_jabatan', 'rtj') . "
            " . $active('trn_riwayat_tipe_karyawan', 'rtk') . "
            " . $active('trn_riwayat_detail_perusahaan', 'rdp');
	}
}
