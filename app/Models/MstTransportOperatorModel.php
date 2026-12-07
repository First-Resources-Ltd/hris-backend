<?php

// Keep in sync with api-employee-self-service/app/Models/MstTransportOperatorModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MstTransportOperatorModel extends ParentModel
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
        $this->table = $this->ess_mst . 'mst_transport_operator';
    }

    // NULL kode_transport_type = usable for any type (travel agent).
    public function transport_type(): BelongsTo
    {
        return $this->belongsTo(MstTransportTypeModel::class, 'kode_transport_type', 'kode');
    }
}
