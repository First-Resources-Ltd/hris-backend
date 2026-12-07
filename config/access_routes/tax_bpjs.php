<?php

// Access keys of routes/web-hris/tax_bpjs.php (same format as config/access_routes.php). Existing keys only, nothing new to seed.
return [
    'GET tax_bpjs/pph21_monthly' => 'hris_web.payroll_processing.pph_21.view',
    'GET tax_bpjs/pph21_annual' => 'hris_web.payroll_processing.pph_21.view',
    'GET tax_bpjs/bpjs_premium' => ['hris_web.payroll_record.employee_bpjs_tk.view', 'hris_web.payroll_record.employee_bpjs_kesehatan.view'],
    'POST tax_bpjs/employee_assign' => [
        'hris_web.payroll_record.employee_ptkp.edit',
        'hris_web.payroll_record.employee_kpp.edit',
        'hris_web.payroll_record.employee_template_pph.edit',
        'hris_web.payroll_record.employee_bpjs_kesehatan.edit',
        'hris_web.payroll_record.employee_npp_bpjs_kesehatan.edit',
        'hris_web.payroll_record.employee_bpjs_tk.edit',
        'hris_web.payroll_record.employee_npp_bpjs_tk.edit',
    ],
    'POST tax_bpjs/employee_membership' => ['hris_web.payroll_record.employee_bpjs_kesehatan.edit', 'hris_web.payroll_record.employee_bpjs_tk.edit'],
];
