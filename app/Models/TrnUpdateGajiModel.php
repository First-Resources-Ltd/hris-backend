<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnUpdateGajiModel extends ParentModel
{
    
    
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->payroll.'trn_update_gaji';
    }

    public function detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnUpdateGajiDetailModel', 'id_trn_personal_salary', 'id');
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }
}
