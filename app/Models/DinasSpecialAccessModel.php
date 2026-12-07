<?php

namespace App\Models;

class DinasSpecialAccessModel extends ParentModel
{
    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean'];

    public function __construct(array $attributes = [])
    {
        parent::__construct();
        $this->table = $this->ess_mst.'mst_dinas_special_access';
        $this->fill($attributes);
    }
}
