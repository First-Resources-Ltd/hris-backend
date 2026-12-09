<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class DinasAccessPermissionService
{
    public function require_key(string $nik, string $token, string $key): void
    {
        // a call of the HRIS Business Trip screens: HRIS checked this key as a User Group button before (BusinessTripController)
        if ($nik !== '' && request()->attributes->get('hris_internal_nik') === $nik) {
            return;
        }
        if ($nik === '' || $token === '') {
            throw new HttpException(401, 'Authentication is required');
        }
        $cache_key = 'dinas_access:'.hash('sha256', $nik.'|'.$token);
        $keys = Cache::get($cache_key);
        if (! is_array($keys)) {
            try {
                $response = Http::withToken($token)->acceptJson()->timeout(5)
                    ->withUserAgent('PostmanRuntime/access-client')
                    ->get(rtrim((string) config('services.users_api.url'), '/').'/api/access/me');
            } catch (Throwable $e) {
                throw new HttpException(503, 'Access service is unavailable', $e);
            }
            $keys = $response->json('data.keys');
            if (! $response->successful() || ! is_array($keys) || array_filter($keys, static fn (mixed $value): bool => ! is_string($value))) {
                throw new HttpException(503, 'Access service is unavailable');
            }
            Cache::put($cache_key, $keys, max(1, (int) config('access.cache_seconds', 60)));
        }
        if (! in_array($key, $keys, true)) {
            throw new HttpException(403, 'Access denied');
        }
    }
}
