<?php

namespace App\Models;

class TrnNewEmployeeEmergencyContactModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_new_employee_emergency_contact';
    }

    public function trn_new_employee(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TrnNewEmployeeModel::class, 'id_trn_new_employee', 'id');
    }
}
