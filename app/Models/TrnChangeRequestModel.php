<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnChangeRequestModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_so_change_request';
    }

    public function approval(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany("App\Models\TrnChangeRequestApprovalModel", "id_trn_so_cr", "id");
    }

    public function cr_so_detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany("App\Models\TrnChangeRequestSODetailModel", "id_trn_so_cr", "id");
    }

    public function cr_trn_people(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany("App\Models\TrnChangeRequestTrnPeopleModel", "id_trn_so_cr", "id");
    }

    public function cr_trn_approval(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany("App\Models\TrnChangeRequestApprovalModel", "id_trn_so_cr", "id");
    }
}
