<?php

namespace App\Recruitment\Http\Middleware;

use App\Recruitment\Support\AccessKeys;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Checks the caller's hris_web access keys: `access:<key>[,<key>...]` on a route means the caller needs at least one of the keys,
 * e.g. `access:hris_web.recruitment.recruitment_cnb_proposal.view`. Runs after ValidateBearerToken, which puts the NIK on the request.
 * The key list comes from api-users-new (GET /api/access/me with the caller's own token) and is cached per NIK. Same behaviour as
 * api-hris's CheckAccess (modes off / log / enforce in config/access.php), except that the keys come from the route, not from a map.
 */
class CheckAccess
{
	public function handle(Request $request, Closure $next, string ...$needed)
	{
		$mode = (string) config('access.mode');
		if ($mode === 'off' || $request->isMethod('OPTIONS')) return $next($request);

		$nik = $this->nik($request);
		$route = $request->method() . ' ' . $request->path();
		$keys = $nik ? $this->keys($nik, (string) $request->bearerToken()) : null;
		if ($keys === null) {
			return $this->refuse($next, $request, $mode, "access would deny: $nik $route, access service gave no answer", 503);
		}

		if (!array_intersect($needed, $keys)) {
			return $this->refuse($next, $request, $mode, "access would deny: $nik $route needs " . implode(' or ', $needed), 403);
		}

		return $next($request);
	}

	private function nik(Request $request): ?string
	{
		$nik = $request->attributes->get('nik');

		return $nik === null || $nik === '' ? null : (string) $nik;
	}

	/** The user's key list, cached per NIK, or null when api-users-new did not give a usable answer (nothing is cached then). */
	private function keys(string $nik, string $token): ?array
	{
		return AccessKeys::of($nik, $token);
	}

	/** log mode: write the warning and let the request through. enforce mode: refuse it. */
	private function refuse(Closure $next, Request $request, string $mode, string $warning, int $code)
	{
		Log::warning($warning);
		if ($mode !== 'enforce') return $next($request);

		$message = $code === 503 ? 'Access service is not available, try again later' : 'Ops.. Access Denied';

		return response()->json(['success' => false, 'data' => [], 'message' => $message], $code);
	}
}
