<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BPJSKesehatanModel extends ParentModel
{
    
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_bpjs_kes";
    }

    public function formula(): HasOne
    {
        return $this->hasOne(BPJSKesehatanFormulaModel::class, 'kode_bpjs_kes', 'kode');
    }

    public function bpjs_kes_detail(): HasMany
    {
        return $this->hasMany(BPJSKesehatanDetailModel::class, 'kode_bpjs_kes', 'kode');
    }

    public function bpjs_kes_detail_date(): HasMany
    {
        return $this->hasMany(BPJSKesehatanDetailDateModel::class, 'kode_bpjs', 'kode');
    }

    ## Rate that applies today, the latest tanggal_efektif that has already started
    ## A tanggal_efektif in the future is not active yet, so it's not taken even when it's the latest
    public function bpjs_kes_detail_date_active(): HasOne
    {
        return $this->hasOne(BPJSKesehatanDetailDateModel::class, 'kode_bpjs', 'kode')->ofMany([
            'tanggal_efektif' => 'max',
            'id' => 'max',
        ], function ($query) {
            $query->where('tanggal_efektif', '<=', Carbon::now('Asia/Jakarta')->toDateString());
        });
    }
}
