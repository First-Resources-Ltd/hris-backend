<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AgamaModel extends ParentModel
{
    
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_agama";
    }

    public function activities()
    {
        return $this->hasMany(ActivityModel::class, 'kode_agama', 'kode');
    }
}
