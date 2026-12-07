<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PinjamanKomponenGajiModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_pinjaman_komponen_gaji";
    }

    public function tipe_pinjaman(): BelongsTo
    {
        return $this->belongsTo(TipePinjamanModel::class, 'kode_pinjaman', 'kode');
    }

    public function komponen_gaji(): BelongsTo
    {
        return $this->belongsTo(KomponenGajiModel::class, 'kode_komponen_gaji', 'kode');
    }
}
