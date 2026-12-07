<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnMedicalDetailModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trans . "trn_medical_detail";
    }

    public function trn_medical(): BelongsTo
    {
        return $this->belongsTo(TrnMedicalModel::class, 'id_trn_medical', 'id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ExpenseModel::class, 'kode_expense', 'kode');
    }
}
