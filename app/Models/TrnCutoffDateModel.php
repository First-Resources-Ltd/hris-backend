<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnCutoffDateModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_cutoff_period";
    }
}
