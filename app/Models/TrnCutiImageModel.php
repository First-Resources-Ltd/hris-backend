<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnCutiImageModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_cuti_image';
    }
}
