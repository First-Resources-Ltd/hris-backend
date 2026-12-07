<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BPJSKesehatanDetailDateModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_bpjs_kes_detail_date";
    }

    public function bpjs_kes(): BelongsTo
    {
        return $this->belongsTo(BPJSKesehatanModel::class, 'kode_bpjs', 'kode');
    }
}
