<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnAkomodasiModel extends ParentModel
{
    protected $connection = 'ess_transaction';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trans . "trn_akomodasi";
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(HotelModel::class, 'kode_hotel', 'kode');
    }
}
