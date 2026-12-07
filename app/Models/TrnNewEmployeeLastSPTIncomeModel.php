<?php

namespace App\Models;

class TrnNewEmployeeLastSPTIncomeModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_new_employee_last_spt_income';
    }

    public function trn_new_employee(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TrnNewEmployeeModel::class, 'id_trn_new_employee', 'id');
    }
}
