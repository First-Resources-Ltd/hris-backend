<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnPinjamanDetailModel extends ParentModel
{
    
    
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_pinjaman_detail";
    }

    public function detail_perusahaan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnDetailPerusahaanModel', 'id_detail_perusahaan', 'id');
    }

    public function trn_posisi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnPosisiModel', 'id_trn_posisi', 'id');
    }

    public function tingkat_jabatan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TingkatJabatanModel', 'kode_tingkat_jabatan', 'kode');
    }

    public function tipe_karyawan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TipeKaryawanModel', 'kode_tipe_karyawan', 'kode');
    }
}
