<?php

namespace App\Http\Controllers;

use App\Models\BiodataModel;
use App\Models\PersonalAccessTokenModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

//# Local development sign-in, so the new web-hris can be tested on localhost without api-users-new.
//# The route exists only when APP_ENV=local AND DEV_LOGIN=true (see routes/api.php). On dev and prod it is not registered at all.
//# It issues the same kind of token as api-users-new: a personal_access_token row named "hris_web", sent as "{id}|{encrypted token}".
class DevLoginController extends BaseController
{
    public function login(Request $request)
    {
        $nik = trim((string) $request->input('nik', ''));
        if ($nik === '') {
            return $this->jsonFalse(['message' => 'Employee ID is required']);
        }

        $biodata = BiodataModel::where('nik', $nik)->first();
        if (! isset($biodata)) {
            return $this->jsonFalse(['message' => 'Employee ID not found in this database']);
        }

        $plain = Str::random(64);
        $pat = new PersonalAccessTokenModel;
        $pat->nik = $biodata->nik;
        $pat->name = 'hris_web';
        $pat->token = $plain;
        $pat->expires_at = Carbon::now()->addHours(12)->format('Y-m-d H:i:s');
        $pat->save();

        return $this->jsonTrue(['data' => [
            'token' => $pat->id.'|'.Crypt::encryptString($plain),
            'nik' => $biodata->nik,
            'nama' => $biodata->nama,
            'access' => ['keys' => ['*']],
        ]]);
    }
}
