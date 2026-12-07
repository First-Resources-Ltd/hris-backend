<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnUpdateGajiDetailModel extends ParentModel
{
    
    
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->payroll.'trn_update_gaji_detail';
    }

    public function komponen_gaji(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KomponenGajiModel', 'kode_komponen_gaji', 'kode');
    }
}
