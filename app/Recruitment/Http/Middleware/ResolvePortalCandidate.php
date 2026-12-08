<?php

namespace App\Recruitment\Http\Middleware;

use App\Recruitment\Models\TrnCandidatePersonalAccessTokenModel;
use Closure;
use Illuminate\Http\Request;

/**
 * Portal 2 routes (/portal/...): the bearer is a candidate login token from api-recruitment-login ("id|token").
 * The token's candidate (the account's current one) is put first among the route parameters as "portal", so the
 * candidate controllers can be reused as they are.
 * - No token, an unknown or expired token, or an expired account (or one past its deletion date): 401.
 * - A password still temporary: 403 {must_change_password: true}, until the candidate changes it at the login service.
 * - After the candidate submits the profile form, only reads are allowed, unless the route group opts out with
 *   portalCandidate:unlocked (the step routes).
 */
class ResolvePortalCandidate
{
	public function handle(Request $request, Closure $next, string $lock = 'locked')
	{
		if (!$request->bearerToken()) {
			return response()->json(['success' => false, 'expired_token' => true, 'data' => [], 'message' => "Request token can't be empty"], 401);
		}

		$token = TrnCandidatePersonalAccessTokenModel::findValid($request->bearerToken());
		$candidate = $token?->account->candidate;
		if (!$candidate) {
			return response()->json(['success' => false, 'expired_token' => false, 'data' => [], 'message' => 'Token Invalid'], 401);
		}

		if ($token->account->is_password_temporary) {
			return response()->json(['success' => false, 'must_change_password' => true, 'data' => [], 'message' => 'Please change your password first.'], 403);
		}

		if ($lock === 'locked' && $candidate->portal_submitted_at && !$request->isMethod('GET')) {
			return response()->json(['success' => false, 'message' => 'Your form has been submitted and can no longer be changed.', 'data' => ['reason' => 'submitted']], 409);
		}

		$token->forceFill(['last_used_at' => now(resolve('app_timezone'))])->save();

		// first, because every portal controller takes the candidate before the route's own ids
		$route = $request->route();
		$route->parameters = ['portal' => $candidate] + $route->parameters();

		return $next($request);
	}
}
