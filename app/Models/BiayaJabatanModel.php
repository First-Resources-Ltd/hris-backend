<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BiayaJabatanModel extends ParentModel
{
    ## berlaku($date): tanggal_awal - tanggal_akhir (empty tanggal_akhir = no end). Payroll only uses aktif = 1 rows
    ## maximum_biaya is the monthly cap: biaya jabatan = min(persentase x bruto, maximum_biaya x jumlah bulan)
    use BerlakuTrait;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_biaya_jabatan";
    }
}
