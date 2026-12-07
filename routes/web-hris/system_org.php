<?php

// New web-hris: System Manager + Organization Design screens (access keys in config/access_routes/system_org.php)

use App\Http\Controllers\WebHris\SystemOrgController;
use Illuminate\Support\Facades\Route;

Route::post('/system_org/jl_group', [SystemOrgController::class, 'insert_jl_group']);
Route::put('/system_org/jl_group', [SystemOrgController::class, 'update_jl_group']);
Route::delete('/system_org/jl_group', [SystemOrgController::class, 'delete_jl_group']);
Route::put('/system_org/tingkat_jabatan_group', [SystemOrgController::class, 'update_tingkat_jabatan_group']);
Route::get('/system_org/{name}', [SystemOrgController::class, 'list'])
    ->whereIn('name', ['kota', 'department', 'tingkat_jabatan', 'posisi', 'perusahaan', 'trn_posisi', 'jl_group']);
