<?php

namespace App\Models;

class TrnIdpActualFileModel extends ParentModel
{
    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->talent_development.'trn_idp_actual_file';
    }

    public function idpActual(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnIdpActualModel', 'idp_actual_id', 'id');
    }
}
