<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnPTKPModel extends ParentModel
{
    
    
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->payroll.'trn_ptkp';
    }

    public function ptkp_ter(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnPTKPTERModel', 'kode_ptkp', 'kode_tipe_ptkp');
    }

    public function tipe_ptkp(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TipePTKPModel', 'kode_tipe_ptkp', 'kode');
    }
}
