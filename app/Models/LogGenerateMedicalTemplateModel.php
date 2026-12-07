<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogGenerateMedicalTemplateModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . 'trn_log_generate_medical_template';
    }

    public function log(): BelongsTo
    {
        return $this->belongsTo(LogGenerateMedicalModel::class, 'id_log_generate_medical', 'id');
    }
}
