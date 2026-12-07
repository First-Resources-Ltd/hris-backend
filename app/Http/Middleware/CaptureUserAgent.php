<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
// use Illuminate\Support\Facades\Log;

class CaptureUserAgent
{
    public function handle(Request $request, Closure $next)
    {
        // Get the user agent from the request
        $userAgent = $request->header('User-Agent');
        // Share the user agent with the application
        app()->instance('user_agent', $userAgent);
        // dd('Capture user agent', $userAgent, resolve('user_agent'));
        return $next($request);
    }
}
