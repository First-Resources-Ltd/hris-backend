<?php

// Access keys of routes/web-hris/time_medical_trip.php (same format as config/access_routes.php)
return [
    'GET tmt/leave_balance' => 'hris_web.ess.generate_cuti.view',
    'GET tmt/leave_transactions' => 'hris_web.ess.leave_schedule.view',
    'PATCH tmt/leave_transactions/cancel' => 'hris_web.ess.leave_schedule.cancel',
    'GET tmt/attendance' => 'hris_web.ess.upload_attendance.view',
    'GET tmt/medical_claims' => ['hris_web.ess.ess_medical_claim.view', 'hris_web.ess.ess_medical_request.view'],
    'PATCH tmt/log_generate_medical/unpost' => 'hris_web.ess.generate_medical.generate',
];
