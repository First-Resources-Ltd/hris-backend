<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;

class TipePinjamanModel extends ParentModel
{
    protected $primaryKey = "kode";
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_tipe_pinjaman";
    }

    public function pinjaman_komponen_gaji(): HasOne
    {
        return $this->hasOne(PinjamanKomponenGajiModel::class, 'kode_pinjaman', 'kode');
    }
}
