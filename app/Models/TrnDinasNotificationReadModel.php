<?php

namespace App\Models;

class TrnDinasNotificationReadModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public $timestamps = false;

    public $incrementing = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_notification_read';
    }
}
