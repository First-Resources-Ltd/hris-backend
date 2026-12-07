<?php

namespace App\Models;

class PTKPModel extends ParentModel
{
    use BerlakuTrait;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_ptkp";
    }
}
