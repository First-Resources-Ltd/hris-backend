<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

## People attached to an employee's BPJS Kesehatan (trn_bpjs_kes), each active one adds BPJS Kesehatan Addition in payroll
class TrnBPJSKesDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_bpjs_kes_detail";
    }

    public function trn_bpjs_kes(): BelongsTo
    {
        return $this->belongsTo(TrnBPJSKesModel::class, 'id_bpjs_kes', 'id');
    }

    ## The covered person, a family member (trn_keluarga) of the employee
    public function keluarga(): BelongsTo
    {
        return $this->belongsTo(TrnKeluargaModel::class, 'id_keluarga', 'id');
    }
}
