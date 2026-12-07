<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasBookingEventModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnDinasBookingEventModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public $timestamps = false;

    protected $casts = ['snapshot' => 'array', 'offer_version' => 'integer'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_booking_event';
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(TrnDinasBookingRoundModel::class, 'id_round', 'id');
    }
}
