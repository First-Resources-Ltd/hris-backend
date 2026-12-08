<?php

use App\Http\Controllers\Hris\Bridge\EssOffboardingController;
use App\Http\Controllers\InternalNotificationController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

// ESS (prefix: hris-ess), with the ESS login of api-users-new (app ess_mobile): the tasks of an employee (the user, 05-12-2026)
// ESS asks before each use whether the employee may still use ESS: the bridge refuses a leaver (403) (the user, 05-12-2026)
Route::get('access', [EssOffboardingController::class, 'access']);
Route::get('offboarding/tasks', [EssOffboardingController::class, 'tasks']);
Route::post('offboarding/clearance/{id}/submit', [EssOffboardingController::class, 'submit'])->whereNumber('id');
Route::post('offboarding/clearance/{id}/confirm', [EssOffboardingController::class, 'confirm'])->whereNumber('id');
Route::post('offboarding/interview/{id}/answers', [EssOffboardingController::class, 'answers'])->whereNumber('id');

// copied from api-employee-self-service (routes/api.php)
// api-portal-recruitment's MSS notifications (header X-Internal-Key, no employee token)
Route::post('/internal/notification', [InternalNotificationController::class, 'store']);
Route::post('/notification/device', [NotificationController::class, 'save_device']);
Route::delete('/notification/device', [NotificationController::class, 'delete_device']);
Route::post('/notification/send', [NotificationController::class, 'send'])->middleware('throttle:push_notification');
Route::get('/notification', [NotificationController::class, 'inbox']);
Route::get('/notification/unread_count', [NotificationController::class, 'unread_count']);
Route::patch('/notification/read_all', [NotificationController::class, 'read_all']);
Route::patch('/notification/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');
Route::delete('/notification/{id}', [NotificationController::class, 'delete_notification'])->whereNumber('id');
