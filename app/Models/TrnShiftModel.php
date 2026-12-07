<?php

namespace App\Models;

// Shift of an employee (ess_transaction.trn_shift), created for a new employee when the draft is approved
class TrnShiftModel extends ParentModel
{
    // Same connection as the other ESS transaction tables
    protected $connection = 'ess_transaction';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_shift';
    }
}
