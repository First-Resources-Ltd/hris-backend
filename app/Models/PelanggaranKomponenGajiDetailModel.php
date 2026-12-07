<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PelanggaranKomponenGajiDetailModel extends ParentModel
{


    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_pelanggaran_komponen_gaji_detail";
    }

    ## The setting is entered as the percent that is cut (50 = cut 50%, 100 = cut all), payroll reads pengali = what is still paid (0.5, 0)
    public static function pengaliDariPersen(float $persen_potongan): float
    {
        return round(1 - $persen_potongan / 100, 4);
    }

    public static function persenDariPengali(float $pengali): float
    {
        return round((1 - $pengali) * 100, 2);
    }

    public function pelanggaran_komponen_gaji(): BelongsTo
    {
        return $this->belongsTo(PelanggaranKomponenGajiModel::class, 'id_pelanggaran_komponen_gaji', 'id');
    }

    public function tingkat_peringatan(): BelongsTo
    {
        return $this->belongsTo(TingkatPeringatanModel::class, 'kode_tingkat_peringatan', 'kode');
    }
}
