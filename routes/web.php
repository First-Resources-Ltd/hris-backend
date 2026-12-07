<?php

use Illuminate\Support\Facades\Route;

// HRIS: the old routes of the team are served only with HRIS_LEGACY_API=true (pen test 03-12-2026)
if (! config('hris.legacy_api')) {
    return;
}

Route::get('/', function () {
    return view('welcome');
});
