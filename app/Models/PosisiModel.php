<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosisiModel extends ParentModel
{
    
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_posisi";
    }

    public function trn_posisi(): HasMany
    {
        return $this->hasMany('App\Models\TrnPosisiModel', 'kode_posisi', 'kode');
    }

    public function details(): HasMany
    {
        return $this->hasMany('App\Models\PosisiDetailModel', 'kode_posisi', 'kode')->orderBy('id');
    }
}
