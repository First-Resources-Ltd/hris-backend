<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasChangeLogModel.php

namespace App\Models;

class TrnDinasChangeLogModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public const UPDATED_AT = null;

    protected $casts = ['changes' => 'array', 'reapproval' => 'boolean', 'notification_pending' => 'boolean'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_change_log';
    }
}
