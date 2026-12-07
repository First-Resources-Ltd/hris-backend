<?php

// Routes of routes/web-hris/system_org.php (same format as config/access_routes.php)
return [
    // full master lists, looked up by almost every screen (dropdowns, code -> name)
    'GET system_org/{name}' => null,
    // job level group (mst_grup_tingkat_jabatan) is edited with the job levels
    'POST system_org/jl_group' => 'hris_web.hr_setup.tingkat_jabatan.create',
    'PUT system_org/jl_group' => 'hris_web.hr_setup.tingkat_jabatan.edit',
    'DELETE system_org/jl_group' => 'hris_web.hr_setup.tingkat_jabatan.delete',
    'PUT system_org/tingkat_jabatan_group' => 'hris_web.hr_setup.tingkat_jabatan.edit',
];
