<?php

namespace App\Models;

/**
 * Saved PDC report: a name and the config JSON (docs/sql/2026-11-14-pdc-report-template.sql).
 */
class TrnTemplateReportPdcModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll.'trn_template_report_pdc';
    }
}
