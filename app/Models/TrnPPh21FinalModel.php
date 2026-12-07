<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnPPh21FinalModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_pph_21_final";
    }

    public function biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'nik', 'nik');
    }
}
