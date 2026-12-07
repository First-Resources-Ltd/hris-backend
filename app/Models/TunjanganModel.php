<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TunjanganModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_tunjangan";
    }

    public function grup_tunjangan(): BelongsTo
    {
        return $this->belongsTo(GrupTunjanganModel::class, 'id_grup_tunjangan', 'id');
    }
}
