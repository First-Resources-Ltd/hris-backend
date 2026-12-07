<?php

// New web-hris: Payroll Management, Loan Administration and Reports (frontend prototype/src/api-30-payroll.js)

use App\Http\Controllers\WebHris\PayrollWebController;
use Illuminate\Support\Facades\Route;

Route::get('/web_hris/payroll/runs', [PayrollWebController::class, 'runs']);
Route::get('/web_hris/payroll/loans', [PayrollWebController::class, 'loans']);
Route::get('/web_hris/payroll/current_salary', [PayrollWebController::class, 'current_salary']);
Route::get('/web_hris/payroll/jadwal_gaji', [PayrollWebController::class, 'jadwal_gaji']);
Route::put('/web_hris/payroll/jadwal_gaji', [PayrollWebController::class, 'update_jadwal_gaji']);
Route::get('/web_hris/payroll/template_gaji_items', [PayrollWebController::class, 'template_gaji_items_list']);
Route::put('/web_hris/payroll/template_gaji_items', [PayrollWebController::class, 'template_gaji_items']);
Route::get('/web_hris/payroll/umr', [PayrollWebController::class, 'umr']);
Route::delete('/web_hris/payroll/umr', [PayrollWebController::class, 'delete_umr']);
Route::delete('/web_hris/payroll/kriteria_gaji', [PayrollWebController::class, 'delete_kriteria_gaji']);
Route::delete('/web_hris/payroll/pinjaman_komponen_gaji', [PayrollWebController::class, 'delete_pinjaman_komponen_gaji']);
