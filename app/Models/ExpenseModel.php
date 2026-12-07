<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseModel extends ParentModel
{
    protected $connection = 'ess_master';
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_expense';
    }

    public function medical_type(): BelongsTo
    {
        return $this->belongsTo(MedicalTypeModel::class, 'kode_medical_type', 'kode');
    }
}
