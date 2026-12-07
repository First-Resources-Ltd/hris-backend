<?php

// Keep in sync with api-employee-self-service/app/Models/MstDinasRoomTypeModel.php

namespace App\Models;

class MstDinasRoomTypeModel extends ParentModel
{
    protected $connection = 'ess_master';
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $casts = [
        'active' => 'integer',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_dinas_room_type';
    }
}
