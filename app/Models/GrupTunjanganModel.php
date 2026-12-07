<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GrupTunjanganModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_grup_tunjangan";
    }

    public function tunjangan(): HasOne
    {
        return $this->hasOne(TunjanganModel::class, 'id_grup_tunjangan', 'id');
    }

    public function komponen_tunjangan(): HasMany
    {
        return $this->hasMany(KomponenTunjanganModel::class, 'id_grup_tunjangan', 'id');
    }

    public function kriteria_tunjangan(): HasMany
    {
        return $this->hasMany(KriteriaTunjanganModel::class, 'id_grup_tunjangan', 'id');
    }
}
