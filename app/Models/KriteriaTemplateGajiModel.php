<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KriteriaTemplateGajiModel extends ParentModel
{
    protected $connection = "payroll_2026";

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_kriteria_template_gaji";
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(PerusahaanModel::class, 'kode_perusahaan', 'kode');
    }

    public function lokasi_fisik(): BelongsTo
    {
        return $this->belongsTo(LokasiModel::class, 'kode_lokasi_fisik', 'kode');
    }

    public function template_gaji(): BelongsTo
    {
        return $this->belongsTo(TemplateGajiModel::class, 'kode_template_gaji', 'kode');
    }
}
