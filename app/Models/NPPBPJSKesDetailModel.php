<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NPPBPJSKesDetailModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_npp_bpjs_kes_detail";
    }

    public function npp_bpjs_kes(): BelongsTo
    {
        return $this->belongsTo(NPPBPJSKesModel::class, 'kode_npp_bpjs_kes', 'kode');
    }

    public function tingkat_jabatan(): BelongsTo
    {
        return $this->belongsTo(TingkatJabatanModel::class, 'kode_tingkat_jabatan', 'kode');
    }
}
