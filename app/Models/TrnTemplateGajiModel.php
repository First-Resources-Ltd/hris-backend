<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnTemplateGajiModel extends ParentModel
{
    
    
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->payroll.'trn_template_gaji';
    }

    public function trn_komponen_gaji(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnKomponenGajiModel', 'id_trn_template_gaji', 'id');
    }

    public function template_gaji(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TemplateGajiModel', 'kode_template_gaji', 'kode');
    }
}
