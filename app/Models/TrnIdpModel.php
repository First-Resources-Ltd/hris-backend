<?php

namespace App\Models;

class TrnIdpModel extends ParentModel
{
    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = [
        'leader_job' => 'object',
        'staff_job' => 'object',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->talent_development . 'trn_idp';
    }

    public function biodata_create(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'created_by', 'nik');
    }

    public function leader(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik_leader', 'nik');
    }

    public function staff(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik_staff', 'nik');
    }

    public function idpTargets(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnIdpTargetModel', 'idp_id', 'id');
    }

    /**
     * Adds `leader_job` and `staff_job` (JSON): the job of the leader/staff as of the date the IDP was
     * registered (created_at), taken from the 4 riwayat tables. Same logic as the ESS TrnIDPModel, so
     * both apps show the same jabatan.
     */
    public function scopeWithJobAtRegistration($query)
    {
        $query->addSelect('trn_idp.*');
        $query->selectRaw('(' . self::job_at_registration_sql('trn_idp.nik_leader') . ') AS leader_job');
        $query->selectRaw('(' . self::job_at_registration_sql('trn_idp.nik_staff') . ') AS staff_job');

        return $query;
    }

    public static function job_at_registration_sql($nikColumn, $dateColumn = 'trn_idp.created_at')
    {
        $hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
        $hr_mst = resolve('db_prefix') . resolve('db_hr_master');
        $date = "DATE({$dateColumn})";

        $active = function ($table, $alias) use ($hr_trn, $nikColumn, $date) {
            return "LEFT JOIN {$hr_trn}{$table} {$alias} ON {$alias}.id = COALESCE(
                (SELECT x.id FROM {$hr_trn}{$table} x WHERE x.nik = {$nikColumn} AND x.tanggal_awal <= {$date}
                    AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir = '0000-00-00' OR x.tanggal_akhir >= {$date})
                    ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1),
                (SELECT x.id FROM {$hr_trn}{$table} x WHERE x.nik = {$nikColumn} ORDER BY x.tanggal_awal, x.id LIMIT 1)
            )";
        };

        return "SELECT JSON_OBJECT(
                'nik', {$nikColumn},
                'nama', (SELECT b.nama FROM {$hr_mst}mst_biodata b WHERE b.nik = {$nikColumn} LIMIT 1),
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
            " . $active('trn_riwayat_tingkat_jabatan', 'rtj') . '
            ' . $active('trn_riwayat_tipe_karyawan', 'rtk') . '
            ' . $active('trn_riwayat_detail_perusahaan', 'rdp');
    }
}
