<?php

// New web-hris, PPh 21 + BPJS group (loaded inside the authenticated group of routes/api.php; access keys in config/access_routes/tax_bpjs.php)

use App\Http\Controllers\WebHris\TaxBpjsController;
use Illuminate\Support\Facades\Route;

Route::get('/tax_bpjs/pph21_monthly', [TaxBpjsController::class, 'pph21_monthly']);
Route::get('/tax_bpjs/pph21_annual', [TaxBpjsController::class, 'pph21_annual']);
Route::get('/tax_bpjs/bpjs_premium', [TaxBpjsController::class, 'bpjs_premium']);
Route::post('/tax_bpjs/employee_assign', [TaxBpjsController::class, 'employee_assign']);
Route::post('/tax_bpjs/employee_membership', [TaxBpjsController::class, 'employee_membership']);
