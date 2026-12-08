<?php

namespace App\Recruitment\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
// use Illuminate\Support\Facades\Log;

class CaptureUserAgent
{
    public function handle(Request $request, Closure $next)
    {
        // Get the user agent from the request
        // '' when the client sends none: a null instance counts as unbound, and resolve('user_agent') would throw
        $userAgent = (string) $request->header('User-Agent', '');
        // Log::info('Log userAgent : ');
        // Log::info($userAgent);

        // Share the user agent with the application
        app()->instance('user_agent', $userAgent);
        // dd('Capture user agent', $userAgent, resolve('user_agent'));
        return $next($request);
    }
}
