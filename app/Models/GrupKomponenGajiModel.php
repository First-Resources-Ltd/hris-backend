<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class GrupKomponenGajiModel extends ParentModel
{
    
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_grup_komponen_gaji";
    }

    public function komponen_gaji(): HasMany
    {
        return $this->hasMany(KomponenGajiModel::class, 'kode_grup_komponen_gaji', 'kode');
    }
}
