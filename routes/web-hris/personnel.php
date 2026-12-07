<?php

use App\Http\Controllers\WebHris\PersonnelController;
use Illuminate\Support\Facades\Route;

// New web-hris, Personnel group (loaded inside the authenticated group of routes/api.php)
Route::get('/personnel/tingkat_peringatan_detail', [PersonnelController::class, 'tingkat_peringatan_detail']);
Route::get('/personnel/pcn_type', [PersonnelController::class, 'pcn_type']);
Route::get('/personnel/location_history', [PersonnelController::class, 'location_history']);
