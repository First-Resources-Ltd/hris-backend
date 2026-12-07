<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosisiDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_posisi_detail";
    }

    public function posisi(): BelongsTo
    {
        return $this->belongsTo('App\Models\PosisiModel', 'kode_posisi', 'kode');
    }
}
