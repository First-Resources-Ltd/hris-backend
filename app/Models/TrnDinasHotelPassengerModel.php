<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasHotelPassengerModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnDinasHotelPassengerModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    protected $casts = [
        'harga' => 'integer',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . 'trn_dinas_hotel_passenger';
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(TrnDinasHotelModel::class, 'id_hotel', 'id');
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(MstDinasMediaModel::class, 'kode_dinas_media', 'kode');
    }

    public function metode_pembayaran(): BelongsTo
    {
        return $this->belongsTo(MstDinasMetodePembayaranModel::class, 'kode_dinas_metode_pembayaran', 'kode');
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(TrnDinasPassengerModel::class, 'id_passenger', 'id');
    }
}
