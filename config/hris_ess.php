<?php

// The ESS of the other team (the user, 04-12-2026): HRIS takes the requests approved in ESS. Off unless HRIS_ESS=on.
return [
    'enabled' => env('HRIS_ESS', 'off') === 'on',
    // a connection that can read the ESS transaction database (only reads)
    'connection' => env('HRIS_ESS_CONNECTION', 'ess'),
    // the table name prefix, e.g. "ess_transaction." when the connection points to another database of the same server
    'prefix' => env('HRIS_ESS_PREFIX', ''),
    // the HRIS user whose rights are used; the transactions show this user as the one who made them
    'user' => env('HRIS_ESS_USER'),
    // the oldest date taken, so the months already paid are not touched
    'from' => env('HRIS_ESS_FROM', '2026-12-01'),
    // the master database of ESS (the Activity master decides the kind of a permit)
    'master_connection' => env('HRIS_ESS_MASTER_CONNECTION', 'ess_master'),
];
