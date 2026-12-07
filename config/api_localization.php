<?php

return [
    // Explicit false disables header negotiation; translated messages remain in place.
    'enabled' => env('API_LOCALIZATION_ENABLED', true),
    'supported_locales' => ['id', 'en'],
    'fallback_locale' => 'id',
];
