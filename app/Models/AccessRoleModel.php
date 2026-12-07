<?php

namespace App\Models;

// Role of the access database (hr_access.mst_role), only read here. The access database has no entry of its own in
// AppServiceProvider, so its name is the DB_PREFIX plus hr_access, same as the other databases
class AccessRoleModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->prefix_access().'mst_role';
    }
}
