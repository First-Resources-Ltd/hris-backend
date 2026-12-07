<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Http\Controllers\BaseController as BaseController;
// use Illuminate\Support\Facades\Log;

class Decrypt
{
    /**
     * Decrypt Request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @param  string|null  ...$guards
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */

    public function handle(Request $request, Closure $next, ...$guards)
    {

        $base = new BaseController();
        $input = $request->all();
        // Log::info('Log Decrypt : ');
        // Log::info($input);
        $newData = [];

        //// ONLY ENCRYPT IF USER AGENT IS NOT POSTMAN
        $uas = $request->server('HTTP_USER_AGENT');
        if (stripos(strtolower($uas), 'postman') === false) {
            // 01 check count request body
            if (count($input) > 0) {
                // 02 loop input
                foreach ($input as $key => $value) {
                    // 03 decrypt encrypted_value
                    $encrypted_value = $value;
                    $decrypted_value = $base->udecode($encrypted_value);
                    // 04 check decrypted_value is json or not
                    if ($base->isJson($decrypted_value)) {
                        // 05 decode decrypted_value if json
                        $decoded_value = (array) json_decode($decrypted_value);
                        // 06 cek decoded_value is array
                        if (count($decoded_value) > 0) {
                            // 07 loop decoded value
                            foreach ($decoded_value as $k => $v) {
                                // 08 assign $newdata from decoded value array
                                $newData[$k] = is_object($v) ? (array) $v : $v;
                            }
                        }
                    }
                }
            }
        }

        if (count($newData) > 0)  {
            // 07 merge newData into request body
            $request->merge($newData);
            // if ($request->has('encrypted_data')) {
            //     // 10 remove encrypted_data request
            //     $request->request->remove('encrypted_data');
            // }
        }
        // Log::info('Log Decrypt New Data: ');
        // Log::info($newData);

        $response = $next($request);
        // dd('Capture Decrypt Middleware, request all:', $request->all());

        return $response;
    }

}
