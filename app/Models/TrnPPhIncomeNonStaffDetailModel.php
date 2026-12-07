<?php

namespace App\Models;

class TrnPPhIncomeNonStaffDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_pph_income_non_staff_detail";
    }

    public function header(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnPPhIncomeNonStaffModel', 'id_trn_pph_income_non_staff', 'id');
    }

    public function kpp(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KPPModel', 'kode_kpp', 'kode');
    }

    public function komponen_pph(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KomponenPPHModel', 'kode_komponen_pph', 'kode');
    }
}
