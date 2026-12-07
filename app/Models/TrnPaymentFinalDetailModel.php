<?php

namespace App\Models;

class TrnPaymentFinalDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_payment_final_detail";
    }

    public function trn_payment_final(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnPaymentFinalModel', 'id_trn_payment_final', 'id');
    }

    public function komponen_gaji(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KomponenGajiModel', 'kode_komponen_gaji', 'kode');
    }
}
