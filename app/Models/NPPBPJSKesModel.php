<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NPPBPJSKesModel extends ParentModel
{
    protected $primaryKey = "kode";
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_npp_bpjs_kes";
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(PerusahaanModel::class, 'kode_perusahaan', 'kode');
    }

    public function detail(): HasMany
    {
        return $this->hasMany(NPPBPJSKesDetailModel::class, 'kode_npp_bpjs_kes', 'kode');
    }
}
