<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnBPJSKesModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_bpjs_kes";
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function npp(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BPJSKesehatanModel', 'kode_npp', 'kode');
    }

    public function bpjs(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BPJSKesehatanModel', 'kode_bpjs', 'kode');
    }

    ## People attached to this BPJS Kesehatan (BPJS Kesehatan Addition)
    public function detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnBPJSKesDetailModel::class, 'id_bpjs_kes', 'id');
    }
}
