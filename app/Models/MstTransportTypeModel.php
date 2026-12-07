<?php

// Keep in sync with api-employee-self-service/app/Models/MstTransportTypeModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MstTransportTypeModel extends ParentModel
{
    protected $connection = 'ess_master';
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $casts = [
        'is_intercity' => 'integer',
        'active' => 'integer',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_transport_type';
    }

    public function location_type(): BelongsTo
    {
        return $this->belongsTo(MstTransportLocationTypeModel::class, 'kode_location_type', 'kode');
    }

    public function operators(): HasMany
    {
        return $this->hasMany(MstTransportOperatorModel::class, 'kode_transport_type', 'kode');
    }
}
