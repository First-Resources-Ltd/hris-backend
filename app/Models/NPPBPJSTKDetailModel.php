<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NPPBPJSTKDetailModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_npp_bpjs_tk_detail";
    }

    public function npp_bpjs_tk(): BelongsTo
    {
        return $this->belongsTo(NPPBPJSTKModel::class, 'kode_npp_bpjs_tk', 'kode');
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
