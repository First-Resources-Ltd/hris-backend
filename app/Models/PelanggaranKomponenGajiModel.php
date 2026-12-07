<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PelanggaranKomponenGajiModel extends ParentModel
{


    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_pelanggaran_komponen_gaji";
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(PerusahaanModel::class, 'kode_perusahaan', 'kode');
    }

    public function komponen_gaji(): BelongsTo
    {
        return $this->belongsTo(KomponenGajiModel::class, 'kode_komponen_gaji', 'kode');
    }

    public function detail(): HasMany
    {
        return $this->hasMany(PelanggaranKomponenGajiDetailModel::class, 'id_pelanggaran_komponen_gaji', 'id');
    }
}
