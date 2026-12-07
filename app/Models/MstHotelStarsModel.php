<?php

// Keep in sync with api-employee-self-service/app/Models/MstHotelStarsModel.php

namespace App\Models;

class MstHotelStarsModel extends ParentModel
{
    protected $connection = 'ess_master';
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $casts = [
        'bintang' => 'integer',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_hotel_stars';
    }
}
