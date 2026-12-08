<?php

namespace App\Models;

class ApprovalCutiPotongGajiModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_approval_cuti_potong_gaji';
    }
}
