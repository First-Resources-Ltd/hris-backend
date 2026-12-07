<?php

// Access keys of routes/web-hris/payroll.php (same format as config/access_routes.php). Existing catalog keys only.

$payrollReports = [
    'hris_web.payroll_processing.payroll_process.view',
    'hris_web.payroll_processing.bonus_thr.view',
    'hris_web.payroll_processing.report_ter.view',
    'hris_web.payroll_processing.report_final.view',
    'hris_web.hr_operation.employee_loan.view',
];

return [
    // salary / THR results of a range of months: payroll process, THR and every payroll report
    'GET web_hris/payroll/runs' => $payrollReports,
    'GET web_hris/payroll/loans' => 'hris_web.hr_operation.employee_loan.view',
    'GET web_hris/payroll/current_salary' => ['hris_web.hr_operation.trn_personal_salary.view', 'hris_web.payroll_record.employee_template_gaji.view'],
    'GET web_hris/payroll/jadwal_gaji' => 'hris_web.payroll_setup.salary_by_schedule.view',
    'PUT web_hris/payroll/jadwal_gaji' => 'hris_web.payroll_setup.salary_by_schedule.create',
    'GET web_hris/payroll/template_gaji_items' => 'hris_web.payroll_setup.template_gaji.view',
    'PUT web_hris/payroll/template_gaji_items' => ['hris_web.payroll_setup.template_gaji.create', 'hris_web.payroll_setup.template_gaji.edit'],
    'GET web_hris/payroll/umr' => 'hris_web.payroll_setup.umr.view',
    'DELETE web_hris/payroll/umr' => 'hris_web.payroll_setup.umr.edit',
    'DELETE web_hris/payroll/kriteria_gaji' => 'hris_web.payroll_setup.kriteria_gaji.edit',
    'DELETE web_hris/payroll/pinjaman_komponen_gaji' => 'hris_web.payroll_setup.pinjaman_komponen_gaji.edit',
];
