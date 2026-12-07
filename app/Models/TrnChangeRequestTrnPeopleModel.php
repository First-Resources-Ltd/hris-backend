<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnChangeRequestTrnPeopleModel extends ParentModel
{
    public $timestamps = false;
    
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_so_change_request_trn_people';
    }
}
