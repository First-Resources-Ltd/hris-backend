<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessTokenModel;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;

class ValidateBearerToken
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next)
    {
        // a call of the HRIS Business Trip screens (BusinessTripController): HRIS signed the user in and checked the right; the
        // attribute is set only in this process, a client cannot send it
        $internal = $request->attributes->get('hris_internal_nik');
        if (is_string($internal) && $internal !== '') {
            $request->attributes->set('nik', $internal);

            return $next($request);
        }

        $token = $request->bearerToken();
        if (!$token) return $this->failed_auth();

        $token_seperate = explode("|", $token);
        if (count($token_seperate) != 2) return $this->token_rejected();

        $token_login = Crypt::decryptString($token_seperate[1]);

        $pat = PersonalAccessTokenModel::where('id', $token_seperate[0])->first();
        if ($pat->token != $token_login || Carbon::parse($pat->expires_at)->lt(Carbon::now()) || $pat->name != "hris_web") return $this->token_rejected();

        // CheckAccess reads the caller's NIK from here, never from the request body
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