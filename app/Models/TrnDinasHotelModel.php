<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasHotelModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TrnDinasHotelModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    protected $casts = [
        'jumlah_kamar' => 'integer',
        'no_gl_urut' => 'integer',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_hotel';
    }

    public function leg(): BelongsTo
    {
        return $this->belongsTo(TrnDinasDestinationModel::class, 'id_destination', 'id');
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(HotelModel::class, 'kode_hotel', 'kode');
    }

    public function travel_agent(): BelongsTo
    {
        return $this->belongsTo(MstTransportOperatorModel::class, 'kode_travel_agent', 'kode');
    }

    public function room_type_requested(): BelongsTo
    {
        return $this->belongsTo(MstDinasRoomTypeModel::class, 'kode_room_type_requested', 'kode');
    }

    public function room_type(): BelongsTo
    {
        return $this->belongsTo(MstDinasRoomTypeModel::class, 'kode_room_type', 'kode');
    }

    public function passengers(): HasMany
    {
        return $this->hasMany(TrnDinasHotelPassengerModel::class, 'id_hotel', 'id');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(TrnDinasHotelRoomModel::class, 'id_hotel', 'id');
    }

    public function current_round(): BelongsTo
    {
        return $this->belongsTo(TrnDinasBookingRoundModel::class, 'id_current_booking_round', 'id');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(TrnDinasBookingRoundModel::class, 'id_hotel', 'id')->orderBy('round_no');
    }

    public function pending_change(): HasOne
    {
        return $this->hasOne(TrnDinasRowChangeRequestModel::class, 'item_id', 'id')->where('item_type', 'hotel')->whereNotNull('pending_key');
    }

    public function reschedule_requests(): HasMany
    {
        return $this->hasMany(TrnDinasRescheduleRequestModel::class, 'item_id', 'id')->where('item_type', 'hotel');
    }

    public function active_reschedule(): HasOne
    {
        return $this->hasOne(TrnDinasRescheduleRequestModel::class, 'item_id', 'id')->where('item_type', 'hotel')->whereNotNull('pending_key');
    }

    public function rejected_reschedule(): HasOne
    {
        return $this->hasOne(TrnDinasRescheduleRequestModel::class, 'item_id', 'id')->where('item_type', 'hotel')->where('status', 'rejected');
    }
}
