<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnRiwayatTipeKaryawanModel extends ParentModel
{

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . "trn_riwayat_tipe_karyawan";
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function tipe_karyawan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TipeKaryawanModel', 'kode_tipe_karyawan', 'kode');
    }
}
