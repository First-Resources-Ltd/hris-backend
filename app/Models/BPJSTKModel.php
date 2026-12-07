<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

## BPJS TK can be picked only in its period tanggal_awal - tanggal_akhir (empty tanggal_akhir = no end), see BerlakuTrait
## The rates still come from mst_bpjs_tk_detail_date by tanggal_efektif
class BPJSTKModel extends ParentModel
{
    use BerlakuTrait;

    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_bpjs_tk";
    }

    public function bpjs_tk_detail(): HasMany
    {
        return $this->hasMany(BPJSTKDetailModel::class, 'kode_bpjs_tk', 'kode');
    }

    public function bpjs_tk_formula(): HasMany
    {
        return $this->hasMany(BPJSTKFormulaModel::class, 'kode_bpjs_tk', 'kode');
    }

    public function bpjs_tk_detail_date(): HasMany
    {
        return $this->hasMany(BPJSTKDetailDateModel::class, 'kode_bpjs_tk', 'kode');
    }

    public function bpjs_tk_detail_date_latest(): HasOne
    {
        return $this->hasOne(BPJSTKDetailDateModel::class, 'kode_bpjs_tk', 'kode')->latestOfMany();
    }

    ## Rate that applies today, the latest tanggal_efektif that has already started
    ## A tanggal_efektif in the future is not active yet, so it's not taken even when it's the latest
    public function bpjs_tk_detail_date_active(): HasOne
    {
        return $this->hasOne(BPJSTKDetailDateModel::class, 'kode_bpjs_tk', 'kode')->ofMany([
            'tanggal_efektif' => 'max',
            'id' => 'max',
        ], function ($query) {
            $query->where('tanggal_efektif', '<=', Carbon::now('Asia/Jakarta')->toDateString());
        });
    }

    public function bpjs_tk_job_level(): HasMany
    {
        return $this->hasMany(BPJSTKJobLevelModel::class, 'kode_bpjs_tk', 'kode');
    }
}
