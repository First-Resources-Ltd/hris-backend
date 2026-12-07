<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateGajiDetailModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_template_gaji_detail";
    }

    public function template_gaji(): BelongsTo
    {
        return $this->belongsTo(TemplateGajiModel::class, 'kode_template_gaji', 'kode');
    }

    public function komponen_gaji(): BelongsTo
    {
        return $this->belongsTo(KomponenGajiModel::class, 'kode_komponen_gaji', 'kode');
    }
}
