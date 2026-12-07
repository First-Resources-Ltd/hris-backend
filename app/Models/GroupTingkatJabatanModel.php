<?php

namespace App\Models;

class GroupTingkatJabatanModel extends ParentModel
{
    // protected $connection = 'hr_master_2024';
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . 'mst_grup_tingkat_jabatan';
    }
}
