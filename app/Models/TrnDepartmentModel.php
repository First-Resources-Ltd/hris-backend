<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnDepartmentModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . "trn_department";
    }

    public function lokasi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\LokasiModel', 'kode_lokasi', 'kode');
    }

    public function department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\DepartmentModel', 'kode_department', 'kode');
    }

    public function posisi(): HasMany
    {
        return $this->hasMany('App\Models\TrnPosisiModel', 'id_trn_department', 'id');
    }
}
