<?php

// Access keys of routes/web-hris/recruit_dev_sys.php (same format as config/access_routes.php).
// The keys follow hris_web.<module>.<screen>.<action>; new keys must be added to the api-users-new catalog.

$rdsConfig = 'hris_web.recruitment.recruitment_config';

return [
    // one URI serves every configuration master, so any of their keys passes
    'GET rds/master/{name}' => ["$rdsConfig.view", 'hris_web.recruitment.recruitment_form_template.view', 'hris_web.recruitment.recruitment_dashboard.view'],
    'POST rds/master/{name}' => ["$rdsConfig.create", 'hris_web.recruitment.recruitment_form_template.create'],
    'PUT rds/master/{name}' => ["$rdsConfig.edit", 'hris_web.recruitment.recruitment_form_template.edit'],
    'DELETE rds/master/{name}' => ["$rdsConfig.delete", 'hris_web.recruitment.recruitment_form_template.delete'],

    'GET rds/ptk' => ['hris_web.recruitment.recruitment_employee_request.view', 'hris_web.recruitment.recruitment_job_vacancy.view', 'hris_web.recruitment.recruitment_dashboard.view',
        'hris_web.recruitment.recruitment_candidate_database.view', 'hris_web.recruitment.recruitment_process.view'],
    'PUT rds/ptk' => 'hris_web.recruitment.recruitment_employee_request.edit',
    'PATCH rds/ptk/approve' => 'hris_web.recruitment.recruitment_employee_request.approve',
    'PATCH rds/ptk/reject' => 'hris_web.recruitment.recruitment_employee_request.approve',
    'PATCH rds/ptk/cancel' => 'hris_web.recruitment.recruitment_employee_request.cancel',
    'PATCH rds/ptk/recruiter' => 'hris_web.recruitment.recruitment_employee_request.assign_recruiter',
    'PATCH rds/ptk/post' => 'hris_web.recruitment.recruitment_employee_request.post',
    'GET rds/job_vacancy' => ['hris_web.recruitment.recruitment_job_vacancy.view', 'hris_web.recruitment.recruitment_dashboard.view'],
    'PUT rds/job_vacancy' => 'hris_web.recruitment.recruitment_job_vacancy.edit',

    'GET rds/candidate' => ['hris_web.recruitment.recruitment_candidate_database.view', 'hris_web.recruitment.recruitment_candidate_personal_data_center.view',
        'hris_web.recruitment.recruitment_process.view', 'hris_web.recruitment.recruitment_dashboard.view'],
    'POST rds/candidate' => ['hris_web.recruitment.recruitment_candidate_database.create', 'hris_web.recruitment.recruitment_process.create'],
    'PUT rds/candidate' => 'hris_web.recruitment.recruitment_candidate_database.edit',
    'DELETE rds/candidate' => 'hris_web.recruitment.recruitment_candidate_database.delete',
    'PUT rds/candidate/personal' => 'hris_web.recruitment.recruitment_candidate_personal_data_center.edit',
    'PATCH rds/candidate/action' => 'hris_web.recruitment.recruitment_candidate_database.edit',
    'PATCH rds/candidate/stage' => 'hris_web.recruitment.recruitment_process.move_stage',
    'GET rds/cnb' => ['hris_web.recruitment.recruitment_cnb_approval.view', 'hris_web.recruitment.recruitment_dashboard.view'],
    'PATCH rds/cnb/decide' => 'hris_web.recruitment.recruitment_cnb_approval.approve',
    'GET rds/onboarding' => ['hris_web.recruitment.recruitment_onboarding.view', 'hris_web.recruitment.recruitment_dashboard.view'],
    'PATCH rds/onboarding/accept' => 'hris_web.recruitment.recruitment_onboarding.accept',
    'PATCH rds/onboarding/letter' => 'hris_web.recruitment.recruitment_onboarding.generate_letter',

    'GET rds/pdr' => 'hris_web.development.pdr_result.view',
];
