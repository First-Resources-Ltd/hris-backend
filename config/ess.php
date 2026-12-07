<?php

return [
    // Approval links must point to ESS, which owns the public shared-token decision handlers.
    'approval_link_base' => env('ESS_APPROVAL_LINK_BASE'),
    'approval_link_ttl_hours' => (int) env('ESS_APPROVAL_LINK_TTL_HOURS', 72),
    'hris_web_url' => env('HRIS_WEB_URL'),
    'mobile_url' => env('ESS_MOBILE_URL'),
];
