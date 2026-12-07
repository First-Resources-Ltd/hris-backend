<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KPPDetailModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_kpp_detail";
    }

    public function kpp(): BelongsTo
    {
        return $this->belongsTo(KPPModel::class, 'kode_kpp', 'kode');
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(PerusahaanModel::class, 'kode_perusahaan', 'kode');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiModel::class, 'kode_lokasi', 'kode');
    }

    public function tingkat_jabatan(): BelongsTo
    {
        return $this->belongsTo(TingkatJabatanModel::class, 'kode_tingkat_jabatan', 'kode');
    }
}
