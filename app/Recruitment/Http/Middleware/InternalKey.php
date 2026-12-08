<?php

namespace App\Recruitment\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * The /internal/* routes, called by api-employee-self-service for the MSS screens (no HR login): the header X-Internal-Key must
 * equal INTERNAL_API_KEY; a missing or wrong key (or no key configured) is a 404, as an unknown route. ESS has checked its own
 * token and sends the employee's NIK as `nik`, which is put on the request like ValidateBearerToken does.
 */
class InternalKey
{
	public function handle(Request $request, Closure $next): mixed
	{
		$key = (string) config('recruitment.internal_api_key');
		if ($key === '' || !hash_equals($key, (string) $request->header('X-Internal-Key'))) abort(404);

		$nik = trim((string) $request->input('nik'));
		if ($nik === '' || strlen($nik) > 20) {
			return response()->json(['success' => false, 'message' => 'The employee NIK is required.', 'data' => ['reason' => 'nik_required']], 400);
		}
		$request->attributes->set('nik', $nik);

		return $next($request);
	}
}
