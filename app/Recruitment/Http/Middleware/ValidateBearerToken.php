<?php

namespace App\Recruitment\Http\Middleware;

use App\Recruitment\Models\PersonalAccessTokenModel;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;

class ValidateBearerToken
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        if (!$token) return $this->failed_auth();

        $token_seperate = explode("|", $token);
        if (count($token_seperate) != 2) return $this->token_rejected();

        // A token that cannot be decrypted, or an unknown token id, is invalid (401), not a server error
        try {
            $token_login = Crypt::decryptString($token_seperate[1]);
        } catch (DecryptException $e) {
            return $this->token_rejected();
        }

        $pat = PersonalAccessTokenModel::where('id', $token_seperate[0])->first();
        if (!$pat || $pat->token != $token_login || Carbon::parse($pat->expires_at)->lt(Carbon::now()) || $pat->name != config('app.token_app_name')) return $this->token_rejected();

        // controllers read the logged-in NIK from here (BaseController::nik) instead of looking the token up again
        $request->attributes->set('nik', $pat->nik);

        return $next($request);
    }

    private function failed_auth($response = null)
    {

        if ($response !== null) {
            // Get the response body if the request failed
            $errorResponse = $response->json();
            return response()->json($errorResponse, 401);

        } else {
            $res = [
                "success" => false,
                "expired_token" => true,
                "data" => [],
                "message" => "Request token can't be empty"
            ];
            return response()->json($res, 401);
        }

    }

    private function token_rejected($response = null)
    {

        if ($response !== null) {
            // Get the response body if the request failed
            $errorResponse = $response->json();
            return response()->json($errorResponse, 401);

        } else {
            $res = [
                "success" => false,
                "expired_token" => false,
                "data" => [],
                "message" => "Token Invalid"
            ];
            return response()->json($res, 401);
        }

    }
}
