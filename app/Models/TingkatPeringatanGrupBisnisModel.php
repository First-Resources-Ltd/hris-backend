<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TingkatPeringatanGrupBisnisModel extends ParentModel
{


    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_tingkat_peringatan_grup_bisnis";
    }

    public function grup_bisnis(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\GrupBisnisModel', 'kode_grup_bisnis', 'kode');
    }

    public function tingkat_peringatan_detail(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TingkatPeringatanDetailModel', 'id_tingkat_peringatan_detail', 'id');
    }
}
