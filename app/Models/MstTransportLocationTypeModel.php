<?php

// Keep in sync with api-employee-self-service/app/Models/MstTransportLocationTypeModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class MstTransportLocationTypeModel extends ParentModel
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
        $this->table = $this->ess_mst . 'mst_transport_location_type';
    }

    public function transport_types(): HasMany
    {
        return $this->hasMany(MstTransportTypeModel::class, 'kode_location_type', 'kode');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(MstTransportLocationModel::class, 'kode_location_type', 'kode');
    }
}
