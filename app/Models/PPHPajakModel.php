<?php

namespace App\Models;

class PPHPajakModel extends ParentModel
{
    use BerlakuTrait;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_pph_pajak";
    }
}
