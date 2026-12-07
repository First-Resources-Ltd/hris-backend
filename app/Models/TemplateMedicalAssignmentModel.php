<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateMedicalAssignmentModel extends ParentModel
{
    protected $connection = 'ess_master';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst . 'mst_template_medical_assignment';
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(TemplateMedicalModel::class, 'id_template_medical', 'id');
    }
}
