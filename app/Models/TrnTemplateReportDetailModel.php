<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnTemplateReportDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_template_report_detail";
    }

    public function template_report(): BelongsTo
    {
        return $this->belongsTo(TrnTemplateReportModel::class, 'id_trn_template_report', 'id');
    }
}
