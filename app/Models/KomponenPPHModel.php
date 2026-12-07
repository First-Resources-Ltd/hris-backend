<?php

namespace App\Models;

class KomponenPPHModel extends ParentModel
{
    protected $primaryKey = "kode";
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_komponen_pph";
    }
}
