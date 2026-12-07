<?php

namespace App\Models;

class EliminasiPinjamanModel extends ParentModel
{
    
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_eliminasi_pinjaman";
    }
}
