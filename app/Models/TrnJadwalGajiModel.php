<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnJadwalGajiModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_jadwal_gaji";
    }

    public function detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnJadwalGajiDetailModel', 'id_trn_jadwal_gaji', 'id');
    }

    public function detail_first(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnJadwalGajiDetailModel', 'id_trn_jadwal_gaji', 'id');
    }

    public function detail_first_paid(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnJadwalGajiDetailModel', 'id_trn_jadwal_gaji', 'id');
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function komponen_gaji(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KomponenGajiModel', 'kode_komponen_gaji', 'kode');
    }
}
