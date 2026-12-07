<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnTransportModel extends ParentModel
{
    protected $connection = 'ess_transaction';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trans . 'trn_transport';
    }

    public function departure(): BelongsTo
    {
        return $this->belongsTo(KotaModel::class, 'departure_city', 'kode');
    }

    public function arrival(): BelongsTo
    {
        return $this->belongsTo(KotaModel::class, 'arrival_city', 'kode');
    }
}
