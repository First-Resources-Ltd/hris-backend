<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasRescheduleRequestModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnDinasRescheduleRequestModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    protected $casts = ['requested_values' => 'array', 'original_values' => 'array', 'offer' => 'array', 'offer_version' => 'integer', 'biaya_reschedule' => 'integer'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_reschedule_request';
    }

    public function items(): HasMany
    {
        return $this->hasMany(TrnDinasRescheduleItemModel::class, 'id_request', 'id');
    }

    public function booking(): TrnDinasTransportModel|TrnDinasHotelModel
    {
        $class = $this->item_type === 'transport' ? TrnDinasTransportModel::class : TrnDinasHotelModel::class;

        return $class::findOrFail($this->item_id);
    }
}
