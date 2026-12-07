<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TingkatPeringatanDetailModel extends ParentModel
{

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_tingkat_peringatan_detail";
    }

    public function pelanggaran(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\PelanggaranModel', 'kode_pelanggaran', 'kode');
    }

    public function tingkat_peringatan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TingkatPeringatanModel', 'kode_tingkat_peringatan', 'kode');
    }
}
