<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KriteriaGajiDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_kriteria_gaji_detail";
    }

    public function kriteria_gaji(): BelongsTo
    {
        return $this->belongsTo(KriteriaGajiModel::class, 'id_kriteria_gaji', 'id');
    }
}
