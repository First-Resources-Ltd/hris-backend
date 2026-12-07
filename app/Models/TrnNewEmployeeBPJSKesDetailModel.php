<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

## Draft of the additional family of a new employee's BPJS Kesehatan, copied to trn_bpjs_kes_detail when the draft is approved
class TrnNewEmployeeBPJSKesDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_new_employee_bpjs_kes_detail';
    }

    public function trn_new_employee(): BelongsTo
    {
        return $this->belongsTo(TrnNewEmployeeModel::class, 'id_trn_new_employee', 'id');
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(TrnNewEmployeeFamilyModel::class, 'id_trn_new_employee_family', 'id');
    }
}
