<?php

return [

    /*
    | Access check on every api route (App\Http\Middleware\CheckAccess, docs/access-check.md).
    |   off     : no check
    |   log     : never blocks, logs "access would deny" for every request that enforce would refuse
    |   enforce : 403 when the user lacks the route's key, 503 when api-users-new cannot answer
    | The route -> key map is config/access_routes.php.
    */
    'mode' => env('ACCESS_CHECK', 'log'),

    // How long the user's key list is kept per NIK. A revoke takes effect within this time.
    'cache_seconds' => 60,

];
