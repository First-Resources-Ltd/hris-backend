<?php

// Keep in sync with api-employee-self-service/app/Models/MstDinasTripTypeModel.php

namespace App\Models;

class MstDinasTripTypeModel extends ParentModel
{
    protected $connection = 'ess_master';
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $casts = [
        'is_international' => 'integer',
        'active' => 'integer',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_dinas_trip_type';
    }
}
