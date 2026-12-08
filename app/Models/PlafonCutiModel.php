<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlafonCutiModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_plafon_cuti';
    }

    public function cuti_detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnCutiDetailModel', 'id_plafon', 'id');
    }
}
