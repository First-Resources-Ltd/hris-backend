<?php

namespace App\Models;

class SettingCutiModel extends ParentModel
{
    protected $primaryKey = 'kode_perusahaan';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_setting_cuti';
    }
}
