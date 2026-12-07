<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BPJSKesehatanFormulaModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table =$this->payroll . "mst_bpjs_kes_formula";
    }

    public function template_gaji(): BelongsTo
    {
        return $this->belongsTo(TemplateGajiModel::class, 'kode_template_gaji', 'kode');
    }

    public function bpjs_kesehatan(): BelongsTo
    {
        return $this->belongsTo(BPJSKesehatanModel::class, 'kode_bpjs_kes', 'kode');
    }
}
