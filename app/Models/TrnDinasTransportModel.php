<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasTransportModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TrnDinasTransportModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_transport';
    }

    public function leg(): BelongsTo
    {
        return $this->belongsTo(TrnDinasDestinationModel::class, 'id_destination', 'id');
    }

    public function transport_type(): BelongsTo
    {
        return $this->belongsTo(MstTransportTypeModel::class, 'kode_transport_type', 'kode');
    }

    public function operator_requested(): BelongsTo
    {
        return $this->belongsTo(MstTransportOperatorModel::class, 'kode_operator_requested', 'kode');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(MstTransportOperatorModel::class, 'kode_operator', 'kode');
    }

    public function travel_agent(): BelongsTo
    {
        return $this->belongsTo(MstTransportOperatorModel::class, 'kode_travel_agent', 'kode');
    }

    public function origin_loc(): BelongsTo
    {
        return $this->belongsTo(MstTransportLocationModel::class, 'origin_location', 'kode');
    }

    public function destination_loc(): BelongsTo
    {
        return $this->belongsTo(MstTransportLocationModel::class, 'destination_location', 'kode');
    }

    public function passengers(): HasMany
    {
        return $this->hasMany(TrnDinasTransportPassengerModel::class, 'id_transport', 'id');
    }

    public function current_round(): BelongsTo
    {
        return $this->belongsTo(TrnDinasBookingRoundModel::class, 'id_current_booking_round', 'id');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(TrnDinasBookingRoundModel::class, 'id_transport', 'id')->orderBy('round_no');
    }

    public function pending_change(): HasOne
    {
        return $this->hasOne(TrnDinasRowChangeRequestModel::class, 'item_id', 'id')->where('item_type', 'transport')->whereNotNull('pending_key');
    }

    public function reschedule_requests(): HasMany
    {
        return $this->hasMany(TrnDinasRescheduleRequestModel::class, 'item_id', 'id')->where('item_type', 'transport');
    }

    public function active_reschedule(): HasOne
    {
        return $this->hasOne(TrnDinasRescheduleRequestModel::class, 'item_id', 'id')->where('item_type', 'transport')->whereNotNull('pending_key');
    }

    public function rejected_reschedule(): HasOne
    {
        return $this->hasOne(TrnDinasRescheduleRequestModel::class, 'item_id', 'id')->where('item_type', 'transport')->where('status', 'rejected');
    }
}
