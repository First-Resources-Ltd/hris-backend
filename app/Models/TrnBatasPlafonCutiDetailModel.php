<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnBatasPlafonCutiDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . "trn_batas_plafon_cuti_detail";
    }

    public function batas_plafon_cuti(): BelongsTo
    {
        return $this->belongsTo(TrnBatasPlafonCutiModel::class, 'id_batas_plafon_cuti', 'id');
    }
}
