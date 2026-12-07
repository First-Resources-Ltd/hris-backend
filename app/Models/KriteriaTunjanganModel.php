<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KriteriaTunjanganModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_kriteria_tunjangan";
    }

    public function grup_tunjangan(): BelongsTo
    {
        return $this->belongsTo(GrupTunjanganModel::class, 'id_grup_tunjangan', 'id');
    }

    public function tingkat_jabatan(): BelongsTo
    {
        return $this->belongsTo(TingkatJabatanModel::class, 'kode_tingkat_jabatan', 'kode');
    }

    public function tipe_karyawan(): BelongsTo
    {
        return $this->belongsTo(TipeKaryawanModel::class, 'kode_tipe_karyawan', 'kode');
    }

    public function agama(): BelongsTo
    {
        return $this->belongsTo(AgamaModel::class, 'kode_agama', 'kode');
    }
}
