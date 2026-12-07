<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnPPhMonthlyModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_pph_monthly";
    }

    public function detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnPPhMonthlyDetailModel', 'id_trn_pph_monthly', 'id');
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }
}
