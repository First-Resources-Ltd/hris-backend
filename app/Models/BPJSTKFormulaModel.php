<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BPJSTKFormulaModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_bpjs_tk_formula";
    }

    public function template_gaji(): BelongsTo
    {
        return $this->belongsTo(TemplateGajiModel::class, 'kode_template_gaji', 'kode');
    }

    public function bpjs_tk(): BelongsTo
    {
        return $this->belongsTo(BPJSTKModel::class, 'kode_bpjs_tk', 'kode');
    }
}
