<?php

namespace App\Models;

// Leave / permission detail rows. Read only here: ESSInputController::delete_ess_master() uses it to see if an activity
// is still used, because trn_izin_detail.kode_activity has no foreign key.
class TrnIzinDetailModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . 'trn_izin_detail';
    }
}
