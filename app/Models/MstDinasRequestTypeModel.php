<?php

// Keep in sync with api-employee-self-service/app/Models/MstDinasRequestTypeModel.php

namespace App\Models;

class MstDinasRequestTypeModel extends ParentModel
{
    protected $connection = 'ess_master';
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $casts = [
        'allow_hotel' => 'integer',
        'allow_ticket' => 'integer',
        'active' => 'integer',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_dinas_request_type';
    }
}
