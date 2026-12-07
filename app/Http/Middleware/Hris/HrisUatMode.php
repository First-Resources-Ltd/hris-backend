<?php

namespace App\Http\Middleware\Hris;

use App\Services\Hris\UatStore;
use Closure;
use Illuminate\Http\Request;

/** The UAT mode and the modules of the server keep their data apart, so only one of them can be used at a time. */
class HrisUatMode
{
    public function handle(Request $request, Closure $next, string $use)
    {
        if (UatStore::on() !== ($use === 'only')) {
            return response()->json(['success' => false, 'code' => 'UAT_MODE', 'message' => $use === 'only'
                ? 'The UAT mode is off.' : 'This is not available in the UAT mode.'], 409);
        }

        return $next($request);
    }
}
