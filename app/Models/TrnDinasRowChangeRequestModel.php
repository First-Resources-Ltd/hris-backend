<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasRowChangeRequestModel.php

namespace App\Models;

class TrnDinasRowChangeRequestModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    protected $casts = ['requested_values' => 'array', 'original_values' => 'array', 'offer_version' => 'integer'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_row_change_request';
    }
}
