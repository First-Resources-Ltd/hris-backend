<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasGlCounterModel.php

namespace App\Models;

class TrnDinasGlCounterModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    protected $primaryKey = 'nama';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $casts = ['last_value' => 'integer'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_gl_counter';
    }
}
