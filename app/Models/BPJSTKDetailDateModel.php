<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BPJSTKDetailDateModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_bpjs_tk_detail_date";
    }

    public function bpjs_tk(): BelongsTo
    {
        return $this->belongsTo(BPJSTKModel::class, 'kode_bpjs_tk', 'kode');
    }
}
