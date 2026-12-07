<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnRiwayatTingkatJabatanModel extends ParentModel
{

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . "trn_riwayat_tingkat_jabatan";
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function tingkat_jabatan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TingkatJabatanModel', 'kode_tingkat_jabatan', 'kode');
    }
}
