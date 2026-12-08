<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table mst_struktur_organisasi_detail in the hr_master database. Department / location come through trn_posisi. */
class StrukturOrganisasiDetailModel extends ParentModel
{
    public $timestamps = false;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = $this->hr_mst . "mst_struktur_organisasi_detail";
    }

    public function trn_posisi(): BelongsTo
    {
        return $this->belongsTo(TrnPosisiModel::class, 'id_trn_posisi', 'id');
    }
}
