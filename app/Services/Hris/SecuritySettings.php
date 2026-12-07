<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;

class SecuritySettings
{
    /** @return array{min:int, complex:string, lock:int, exp:int, sess:int} */
    public function get(): array
    {
        $v = json_decode((string) DB::connection('hris')->table('settings')->where('setting_key', 'security')->value('value'), true);

        return array_merge(config('hris.security_default'), is_array($v) ? $v : []);
    }
}
