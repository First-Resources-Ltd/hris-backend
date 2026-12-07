<?php

namespace App\Http\Middleware\Hris;

use Closure;
use Illuminate\Http\Request;

/** For every HRIS request: refuses changes sent by another website, and answers are never kept by the browser. */
class HrisRequest
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethodSafe()) {
            $origin = $request->headers->get('Origin');
            $site = $request->headers->get('Sec-Fetch-Site');
            if (($origin !== null && rtrim($origin, '/') !== rtrim((string) config('hris.origin'), '/')) || $site === 'cross-site') {
                return $this->finish(response()->json(['success' => false, 'code' => 'ORIGIN', 'message' => 'This request does not come from HRIS.'], 403));
            }
            if (! $request->isJson()) {
                return $this->finish(response()->json(['success' => false, 'code' => 'JSON', 'message' => 'Send the data as JSON.'], 415));
            }
        }

        return $this->finish($next($request));
    }

    private function finish($response)
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
