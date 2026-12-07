<?php

namespace App\Models;

class ShiftDetailModel extends ParentModel
{

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . "mst_shift_detail";
    }

    public function shift()
    {
        return $this->belongsTo(ShiftModel::class, 'kode_shift', 'kode');
    }
}
