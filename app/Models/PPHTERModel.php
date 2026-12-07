<?php

namespace App\Models;

class PPHTERModel extends ParentModel
{
    use BerlakuTrait;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_pph_ter";
    }
}
