<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BPJSTKDetailModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_bpjs_tk_detail";
    }

    public function bpjs_tk(): BelongsTo
    {
        return $this->belongsTo(BPJSTKModel::class, 'kode_bpjs_tk', 'kode');
    }

    public function detail_perusahaan(): BelongsTo
    {
        return $this->belongsTo(TrnDetailPerusahaanModel::class, 'id_detail_perusahaan', 'id');
    }

    public function tipe_karyawan(): BelongsTo
    {
        return $this->belongsTo(TipeKaryawanModel::class, 'kode_tipe_karyawan', 'kode');
    }
}
