<?php

// Keep in sync with api-employee-self-service/app/Models/MstHotelRoomTypeModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Link table, primary key is (kode_hotel, kode_room_type). Written through HotelModel::room_types(), never saved row by row.
class MstHotelRoomTypeModel extends ParentModel
{
    protected $connection = 'ess_master';
    protected $primaryKey = 'kode_hotel';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_hotel_room_type';
    }

    // A hotel without any link row has no restriction.
    public static function offers(?string $kode_hotel, string $kode_room_type): bool
    {
        if ($kode_hotel === null || $kode_hotel === '' || !self::where('kode_hotel', $kode_hotel)->exists()) {
            return true;
        }
        return self::where('kode_hotel', $kode_hotel)->where('kode_room_type', $kode_room_type)->exists();
    }

    public function room_type(): BelongsTo
    {
        return $this->belongsTo(MstDinasRoomTypeModel::class, 'kode_room_type', 'kode');
    }
}
