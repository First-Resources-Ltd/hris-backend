<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnPPHTemplateModel extends ParentModel
{
    
    
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->payroll . 'trn_template_pph';
    }

    public function template_pph(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\PPHTemplateModel', 'id', 'id_template_pph')->latestOfMany();
    }
}
