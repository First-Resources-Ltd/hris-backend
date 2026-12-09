<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Checks the caller's hris_web access keys against config/access_routes.php. Runs after ValidateBearerToken,
 * which puts the NIK on the request. The key list comes from api-users-new (GET /api/access/me with the caller's
 * own token) and is cached per NIK. Mode from config/access.php: off, log (never blocks) or enforce.
 * See docs/access-check.md.
 */
class CheckAccess
{
    public function handle(Request $request, Closure $next)
    {
        $mode = config('access.mode');
        if ($mode === 'off' || $request->isMethod('OPTIONS')) return $next($request);
        // HRIS checked the right of its user before (BusinessTripController, User Group buttons)
        if (is_string($request->attributes->get('hris_internal_nik'))) return $next($request);

        $route = $this->routeName($request);
        $map = config('access_routes', []);

        if (!array_key_exists($route, $map)) {
            return $this->refuse($request, $next, $mode, "access would deny: {$this->nik($request)} $route is not in config/access_routes.php", 403);
        }

        // null = any logged-in hris_web user, false = no hris_web screen uses the route
        $needed = $map[$route];
        if ($needed === null) return $next($request);
        if ($needed === false) {
            return $this->refuse($request, $next, $mode, "access would deny: {$this->nik($request)} $route is closed (false in config/access_routes.php)", 403);
        }
        $needed = (array) $needed;

        $nik = $this->nik($request);
        $keys = $nik ? $this->keys($nik, (string) $request->bearerToken()) : null;
        if ($keys === null) {
            return $this->refuse($request, $next, $mode, "access would deny: $nik $route, access service gave no answer", 503);
        }

        if (!array_intersect($needed, $keys)) {
            return $this->refuse($request, $next, $mode, "access would deny: $nik $route needs " . implode(' or ', $needed), 403);
        }

        return $next($request);
    }

    /** "<METHOD> <uri>" as used in config/access_routes.php, e.g. "DELETE agama", "GET new_employee/{id}". */
    private function routeName(Request $request): string
    {
        $method = $request->isMethod('HEAD') ? 'GET' : $request->method();
        $uri = preg_replace('#^api/#', '', $request->route()->uri());

        return "$method $uri";
    }

    private function nik(Request $request): ?string
    {
        $nik = $request->attributes->get('nik');

        return $nik === null || $nik === '' ? null : (string) $nik;
    }

    /**
     * The keys this middleware already cached for the NIK during this request, without asking api-users-new again.
     * Empty when nothing is cached (e.g. ACCESS_CHECK=off), so a caller treats the user as holding no extra key.
     */
    public static function cachedKeys(string $nik): array
    {
        $keys = Cache::get("access_keys:$nik");

        return is_array($keys) ? $keys : [];
    }

    /** The user's key list, cached per NIK, or null when api-users-new did not give a usable answer. */
    private function keys(string $nik, string $token): ?array
    {
        $cacheKey = "access_keys:$nik";
        $keys = Cache::get($cacheKey);
        if (is_array($keys)) return $keys;

        try {
            // A User-Agent containing "postman" makes api-users-new answer in plain JSON instead of encrypted
            $response = Http::withToken($token)->acceptJson()->timeout(5)
                ->withUserAgent('PostmanRuntime/access-client')
                ->get(config('services.users_api.url') . '/api/access/me');
        } catch (\Throwable $e) {
            Log::warning('access check: users API unreachable: ' . $e->getMessage());
            return null;
        }

        $keys = $response->json('data.keys');
        if (!$response->ok() || !is_array($keys)) {
            Log::warning('access check: users API answered HTTP ' . $response->status());
            return null;
        }

        Cache::put($cacheKey, $keys, config('access.cache_seconds', 60));

        return $keys;
    }

    /** log mode: write the warning and let the request through. enforce mode: refuse it. */
    private function refuse(Request $request, Closure $next, string $mode, string $warning, int $code)
    {
        Log::warning($warning);
        if ($mode !== 'enforce') return $next($request);

        $message = $code === 503 ? 'Access service is not available, try again later' : 'Ops.. Access Denied';

        return response()->json(['success' => false, 'data' => [], 'message' => $message], $code);
    }
}
