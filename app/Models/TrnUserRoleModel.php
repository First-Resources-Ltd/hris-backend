<?php

namespace App\Models;

// Role of a user (hr_access.trn_user_role, primary key nik + role_id), no id and no updated_at
class TrnUserRoleModel extends ParentModel
{
    protected $primaryKey = 'nik';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->prefix_access().'trn_user_role';
    }
}
