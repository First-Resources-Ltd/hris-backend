<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnKomponenGajiModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_komponen_gaji";
    }

    public function komponen_gaji(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KomponenGajiModel', 'kode_komponen_gaji', 'kode');
    }

    public function trn_template_gaji(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnTemplateGajiModel', 'id_trn_template_gaji', 'id');
    }
}
