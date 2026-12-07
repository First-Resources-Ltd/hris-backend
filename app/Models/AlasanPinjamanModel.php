<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AlasanPinjamanModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_alasan_pinjaman";
    }
}
