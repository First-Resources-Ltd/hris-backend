<?php

// Keep in sync with api-employee-self-service/app/Models/MstDinasRouteTypeModel.php

namespace App\Models;

class MstDinasRouteTypeModel extends ParentModel
{
    protected $connection = 'ess_master';
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $casts = [
        'is_round_trip' => 'integer',
        'end_date_estimable' => 'integer',
        'min_legs' => 'integer',
        'must_return_to_origin' => 'integer',
        'active' => 'integer',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_dinas_route_type';
    }
}
