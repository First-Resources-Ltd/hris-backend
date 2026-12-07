<?php

// New web-hris: Leave, Time, Medical and Business trip screens (access keys in config/access_routes/time_medical_trip.php)

use App\Http\Controllers\WebHris\TimeMedicalTripController;
use Illuminate\Support\Facades\Route;

Route::get('/tmt/leave_balance', [TimeMedicalTripController::class, 'leave_balance']);
Route::get('/tmt/leave_transactions', [TimeMedicalTripController::class, 'leave_transactions']);
Route::patch('/tmt/leave_transactions/cancel', [TimeMedicalTripController::class, 'cancel_leave']);
Route::get('/tmt/attendance', [TimeMedicalTripController::class, 'attendance']);
Route::get('/tmt/medical_claims', [TimeMedicalTripController::class, 'medical_claims']);
Route::patch('/tmt/log_generate_medical/unpost', [TimeMedicalTripController::class, 'unpost_log_generate_medical']);
