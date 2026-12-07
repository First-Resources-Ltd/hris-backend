<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SOModel extends ParentModel
{
    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_struktur_organisasi';
    }

    public function so_detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\SODetailModel', 'id_so', 'id');
    }

    public function change_request(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnChangeRequestModel', 'id_so', 'id')->latestOfMany();
    }

    public function change_requests(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnChangeRequestModel', 'id_so', 'id');
    }
}
