<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasHotelRoomModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnDinasHotelRoomModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    protected $casts = [
        'smoking_room' => 'integer',
        'breakfast_included' => 'integer',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . 'trn_dinas_hotel_room';
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(TrnDinasHotelModel::class, 'id_hotel', 'id');
    }

    public function room_type(): BelongsTo
    {
        return $this->belongsTo(MstDinasRoomTypeModel::class, 'kode_room_type', 'kode');
    }
}
