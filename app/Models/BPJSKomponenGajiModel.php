<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BPJSKomponenGajiModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_bpjs_komponen_gaji";
    }

    public function komponen_gaji(): BelongsTo
    {
        return $this->belongsTo(KomponenGajiModel::class, 'kode_komponen_gaji', 'kode');
    }
}
