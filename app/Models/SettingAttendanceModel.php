<?php

namespace App\Models;

/**
 * Setting koreksi kehadiran ESS per perusahaan (ess_master.mst_setting_attendance), dibaca api-employee-self-service
 * (AttendanceCorrectionService). max_hari_mundur = hari kerja ke belakang, max_revisi = hari koreksi yang di-approve atasan
 * per bulan (NULL = tanpa batas).
 */
class SettingAttendanceModel extends ParentModel
{
    const DEFAULT_MAX_HARI_MUNDUR = 14;

    protected $primaryKey = 'kode_perusahaan';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_setting_attendance';
    }

    /** Baris setting perusahaan; dibuat dengan nilai default bila belum ada. */
    public static function forPerusahaan(string $kode, string $nik): self
    {
        $model = self::find($kode);
        if ($model) return $model;

        $model = new self();
        $model->kode_perusahaan = $kode;
        $model->max_hari_mundur = self::DEFAULT_MAX_HARI_MUNDUR;
        $model->max_revisi = null;
        $model->created_by = $nik;
        $model->created_at = now()->format('Y-m-d H:i:s');
        return $model;
    }
}
