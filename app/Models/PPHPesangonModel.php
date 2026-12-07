<?php

namespace App\Models;

class PPHPesangonModel extends ParentModel
{
    use BerlakuTrait;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_pph_pesangon";
    }
}
