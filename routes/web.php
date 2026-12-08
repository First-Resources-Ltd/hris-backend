<?php

use Illuminate\Support\Facades\Route;

// copied from api-employee-self-service (routes/web.php): the approval links sent by email. Before the legacy guard so they load.
Route::get('/approval/{token}', [\App\Http\Controllers\ApprovalLinkController::class, 'show'])->where('token', '[A-Za-z0-9]{40,64}');
Route::post('/approval/{token}', [\App\Http\Controllers\ApprovalLinkController::class, 'reject'])->where('token', '[A-Za-z0-9]{40,64}');

// HRIS: the old routes of the team are served only with HRIS_LEGACY_API=true (pen test 03-12-2026)
if (! config('hris.legacy_api')) {
    return;
}

Route::get('/', function () {
    return view('welcome');
});
