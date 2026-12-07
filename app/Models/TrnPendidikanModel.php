<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnPendidikanModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . "trn_pendidikan";
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function institusi_pendidikan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\InstitusiPendidikanModel', 'kode_institusi', 'kode');
    }

    public function jurusan_pendidikan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\JurusanPendidikanModel', 'kode_jurusan_pendidikan', 'kode');
    }
}
