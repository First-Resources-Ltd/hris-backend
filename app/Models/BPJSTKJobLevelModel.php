<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BPJSTKJobLevelModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_bpjs_tk_job_level";
    }

    public function bpjs_tk(): BelongsTo
    {
        return $this->belongsTo(BPJSTKModel::class, 'kode_bpjs_tk', 'kode');
    }

    public function tingkat_jabatan(): BelongsTo
    {
        return $this->belongsTo(TingkatJabatanModel::class, 'kode_tingkat_jabatan', 'kode');
    }
}
