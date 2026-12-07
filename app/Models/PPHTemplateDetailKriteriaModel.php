<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PPHTemplateDetailKriteriaModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_template_pph_detail_kriteria";
    }

    public function pph_template(): BelongsTo
    {
        return $this->belongsTo(PPHTemplateModel::class, 'id_template_pph', 'id');
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(PerusahaanModel::class, 'kode_perusahaan', 'kode');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiModel::class, 'kode_lokasi', 'kode');
    }

    public function tipe_karyawan(): BelongsTo
    {
        return $this->belongsTo(TipeKaryawanModel::class, 'kode_tipe_karyawan', 'kode');
    }
}
