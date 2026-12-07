<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PPHTemplateDetailModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_template_pph_detail_gaji";
    }

    public function pph_template(): BelongsTo
    {
        return $this->belongsTo(PPHTemplateModel::class, 'id_pph_template', 'id');
    }

    public function komponen_pph(): BelongsTo
    {
        return $this->belongsTo(KomponenPPHModel::class, 'kode_komponen_pph', 'kode');
    }

    public function komponen_gaji(): BelongsTo
    {
        return $this->belongsTo(KomponenGajiModel::class, 'kode_komponen_gaji', 'kode');
    }

    public function trn_komponen_gaji(): HasMany
    {
        return $this->hasMany(TrnKomponenGajiModel::class, 'kode_komponen_gaji', 'kode_komponen_gaji');
    }
}
