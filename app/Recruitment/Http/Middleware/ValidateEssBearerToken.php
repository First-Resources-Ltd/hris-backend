<?php

namespace App\Recruitment\Http\Middleware;

use App\Recruitment\Models\PersonalAccessTokenModel;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;

/**
 * The employee's own ESS mobile token (`Bearer <id>|<encrypted token>`, row name `ess_mobile` in the HR master's
 * personal_access_token), for the /mss/* routes the ESS app calls directly. Same check as api-employee-self-service's
 * ValidateBearerToken, which does not look at expires_at either (many ess_mobile tokens have none). The NIK comes from the token
 * row, never from the request, and goes on the request like ValidateBearerToken does.
 */
class ValidateEssBearerToken
{
	private const TOKEN_NAME = 'ess_mobile';

	public function handle(Request $request, Closure $next): Response
	{
		$token = $request->bearerToken();
		if (!$token) return $this->refuse("Request token can't be empty", true);

		$parts = explode('|', $token);
		if (count($parts) !== 2) return $this->refuse('Token Invalid', false);

		try {
			$plain = Crypt::decryptString($parts[1]);
		} catch (DecryptException $e) {
			return $this->refuse('Token Invalid', false);
		}

		/** @var ?PersonalAccessTokenModel $pat */
		$pat = PersonalAccessTokenModel::where('id', $parts[0])->first();
		if (!$pat || $pat->token != $plain || $pat->name !== self::TOKEN_NAME) return $this->refuse('Token Invalid', false);

		$request->attributes->set('nik', (string) $pat->nik);

		return $next($request);
	}

	private function refuse(string $message, bool $expired): Response
	{
		return response()->json(['success' => false, 'expired_token' => $expired, 'data' => [], 'message' => $message], 401);
	}
}
