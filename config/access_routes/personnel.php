<?php

// Access keys of routes/web-hris/personnel.php (same format as config/access_routes.php)
return [
    'GET personnel/tingkat_peringatan_detail' => [
        'hris_web.hr_setup.tingkat_pelanggaran.view',
        'hris_web.hr_operation.trn_pelanggaran.view',
    ],
    'GET personnel/pcn_type' => 'hris_web.hr_operation.employee_movement.view',
    'GET personnel/location_history' => 'hris_web.employee.personal_data_center.view_personal',
];
