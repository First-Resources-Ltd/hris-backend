<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BPJSKesehatanDetailModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_bpjs_kes_detail";
    }

    public function bpjs_kes(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BPJSKesehatanModel', 'kode_bpjs_kes', 'kode');
    }

    public function tingkat_jabatan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TingkatJabatanModel', 'kode_tingkat_jabatan', 'kode');
    }
}
