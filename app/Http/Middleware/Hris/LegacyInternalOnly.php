<?php

namespace App\Http\Middleware\Hris;

use Closure;
use Illuminate\Http\Request;

/**
 * The old API (routes/api.php) is off for outside callers unless HRIS_LEGACY_API=true (pen test 03-12-2026). With
 * HRIS_BUSINESS_TRIP=on its routes are loaded for the Business Trip screens of HRIS only: they run inside this process
 * (BusinessTripController sets the attribute); every other caller gets 404 as before.
 */
class LegacyInternalOnly
{
    public function handle(Request $request, Closure $next)
    {
        if (config('hris.legacy_api') || is_string($request->attributes->get('hris_internal_nik'))) {
            return $next($request);
        }

        return response()->json(['message' => 'Not Found'], 404);
    }
}
