<?php

namespace App\Models;

class TunjanganPrestasiModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_tunjangan_prestasi";
    }
}
