<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateMedicalExpenseModel extends ParentModel
{
    protected $connection = 'ess_master';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_template_medical_expense';
    }

    public function detail(): BelongsTo
    {
        return $this->belongsTo(TemplateMedicalDetailModel::class, 'id_template_medical_detail', 'id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ExpenseModel::class, 'kode_expense', 'kode');
    }
}
