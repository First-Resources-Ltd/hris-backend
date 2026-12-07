<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnKeluargaModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . "trn_keluarga";
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function status_pernikahan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\StatusPernikahanModel', 'kode_status_pernikahan', 'kode');
    }

    // the family member's own employee data, when they also work here (nik_karyawan)
    public function karyawan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik_karyawan', 'nik');
    }
}
