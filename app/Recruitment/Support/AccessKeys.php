<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The caller's hris_web access keys, from api-users-new (GET /api/access/me with the caller's own token), kept per NIK for
 * config('access.cache_seconds'). Shared by the `access` middleware (CheckAccess) and RecruiterScope.
 */
class AccessKeys
{
	/** The user's key list, or null when api-users-new did not give a usable answer (nothing is cached then). */
	public static function of(string $nik, string $token): ?array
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

		Cache::put($cacheKey, $keys, (int) config('access.cache_seconds', 60));

		return $keys;
	}
}
