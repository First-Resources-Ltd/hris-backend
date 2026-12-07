<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class KPPModel extends ParentModel
{
    protected $primaryKey = "kode";
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_kpp";
    }

    public function detail(): HasMany
    {
        return $this->hasMany(KPPDetailModel::class, 'kode_kpp', 'kode');
    }

    ## Aktif NPWP of the KPP, the first row by id when a KPP has more than one (same row the bupot report takes)
    public function npwp_perusahaan(): HasOne
    {
        return $this->hasOne(NPWPPerusahaanModel::class, 'kode_kpp', 'kode')->where('aktif', 1)->orderBy('id');
    }
}
