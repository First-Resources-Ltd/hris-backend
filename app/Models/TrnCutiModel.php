<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnCutiModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . "trn_cuti";
    }

    public function detail(): HasMany
    {
        return $this->hasMany(TrnCutiDetailModel::class, 'id_header', 'id');
    }
}
