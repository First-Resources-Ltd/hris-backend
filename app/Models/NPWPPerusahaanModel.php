<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NPWPPerusahaanModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_npwp_perusahaan";
    }

    public function kpp(): BelongsTo
    {
        return $this->belongsTo(KPPModel::class, 'kode_kpp', 'kode');
    }

    public function biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'nik_penanggung_jawab', 'nik');
    }
}
