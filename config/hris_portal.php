<?php

// The recruitment portal of the candidates (api-portal-recruitment). HR works only in HRIS 3200 (the user, 05-12-2026):
// the recruitment screens of HRIS call the HR endpoints of the portal through HRIS, for the signed-in user.
// Off unless the three values are set. The key and the salt are secrets of the installation (never in git, never logged).
return [
    'url' => rtrim((string) env('HRIS_PORTAL_URL', ''), '/'),
    // the INTERNAL_API_KEY of the portal: HRIS sends it with the NIK of its user
    'key' => (string) env('HRIS_PORTAL_KEY', ''),
    // the APP_SALT of the portal: its answers are encrypted with it
    'salt' => (string) env('HRIS_PORTAL_SALT', ''),
    'timeout' => 30,

    // Only these first parts of a portal address may be called, each with the HRIS menu that allows it.
    // Reading needs the menu; Add for POST, Edit for PUT/PATCH, Delete for DELETE. Setup lists are kept in HRIS, not here.
    'paths' => [
        'recruitment-dashboard' => '/recruitment_dashboard',
        'talent-requests' => '/recruitment_employee_request',
        'vacancy' => '/recruitment_job_vacancy',
        'candidate-database' => '/recruitment_candidate_database',
        'talent-pools' => '/recruitment_candidate_database',
        'candidates' => '/recruitment_process',
        'applied-candidates' => '/recruitment_process',
        'candidate-forms' => '/recruitment_process',
        'shortlist' => '/recruitment_shortlist',
        'interviews' => '/recruitment_process',
        'interviewer' => '/recruitment_process',
        'psikotes' => '/recruitment_psychotest',
        'technical-tests' => '/recruitment_process',
        'mcus' => '/recruitment_process',
        'offerings' => '/recruitment_process',
        'offering-proposals' => '/recruitment_process',
        'document-administrations' => '/recruitment_process',
        'onboardings' => '/recruitment_onboarding',
        'cnb-approvals' => '/recruitment_cnb_approval',
        'contract-letters' => '/recruitment_contract_letter',
        // lookups the screens of the process use
        'atasan' => '/recruitment_process',
        'karyawan' => '/recruitment_process',
        'lokasi' => '/recruitment_process',
        'posisi' => '/recruitment_process',
        'struktur-organisasi' => '/recruitment_employee_request',
        'tipe-karyawan' => '/recruitment_employee_request',
    ],

    // actions with their own menu or button (* = one part of the address, such as the PTK code)
    'actions' => [
        'talent-requests/*/od-verify' => ['/recruitment_employee_request', 'Approve'],
        'talent-requests/*/od-reject' => ['/recruitment_employee_request', 'Approve'],
        'talent-requests/*/vacancy' => ['/recruitment_job_vacancy', null],
    ],
];
