<?php

namespace App\Models;

class TrnCutoffMedicalModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_cutoff_medical";
    }
}
