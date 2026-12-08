<?php

namespace App\Models;

class MstKomponenGajiModel extends ParentModel
{
    protected $primaryKey = 'kode';
    protected $keyType = 'string';
    public $incrementing = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_komponen_gaji";
    }
}
