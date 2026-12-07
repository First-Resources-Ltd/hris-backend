<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LokasiModel extends ParentModel
{
    
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_lokasi";
    }

    public function lokasi_grup(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\LokasiGrupModel', 'kode_lokasi_grup', 'kode');
    }

    public function tipe_lokasi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TipeLokasiModel', 'kode_tipe_lokasi', 'kode');
    }

    public function shift(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\ShiftModel', 'kode_lokasi', 'kode');
    }

    public function kota(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KotaModel', 'kode_kota', 'kode');
    }
}
