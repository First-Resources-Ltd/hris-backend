<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnCutiDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . "trn_cuti_detail";
    }

    public function trn_cuti(): BelongsTo
    {
        return $this->belongsTo(TrnCutiModel::class, 'id_header', 'id');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(ActivityModel::class, 'kode_activity', 'kode');
    }

    public function plafon_cuti(): BelongsTo
    {
        return $this->belongsTo(TrnPlafonCutiModel::class, 'id_plafon', 'id');
    }
}
