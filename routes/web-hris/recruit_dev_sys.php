<?php

// New web-hris: Recruitment and Development screens (frontend prototype/src/api-60-recruit-dev-sys.js).
// Included inside the authenticated route group of routes/api.php.

use App\Http\Controllers\WebHris\RecruitDevSysDevelopmentController;
use App\Http\Controllers\WebHris\RecruitDevSysMasterController;
use App\Http\Controllers\WebHris\RecruitDevSysProcessController;
use Illuminate\Support\Facades\Route;

// Recruitment configuration masters, {name} as in RecruitDevSysMasterController::DEFS (+ company_letter)
Route::get('/rds/master/{name}', [RecruitDevSysMasterController::class, 'index'])->where('name', '[a-z_]+');
Route::post('/rds/master/{name}', [RecruitDevSysMasterController::class, 'store'])->where('name', '[a-z_]+');
Route::put('/rds/master/{name}', [RecruitDevSysMasterController::class, 'update'])->where('name', '[a-z_]+');
Route::delete('/rds/master/{name}', [RecruitDevSysMasterController::class, 'destroy'])->where('name', '[a-z_]+');

// Employee Request (PTK) and Job Vacancy
Route::get('/rds/ptk', [RecruitDevSysProcessController::class, 'ptk']);
Route::put('/rds/ptk', [RecruitDevSysProcessController::class, 'ptkUpdate']);
Route::patch('/rds/ptk/approve', [RecruitDevSysProcessController::class, 'ptkApprove']);
Route::patch('/rds/ptk/reject', [RecruitDevSysProcessController::class, 'ptkReject']);
Route::patch('/rds/ptk/cancel', [RecruitDevSysProcessController::class, 'ptkCancelRequest']);
Route::patch('/rds/ptk/recruiter', [RecruitDevSysProcessController::class, 'ptkRecruiter']);
Route::patch('/rds/ptk/post', [RecruitDevSysProcessController::class, 'ptkPost']);
Route::get('/rds/job_vacancy', [RecruitDevSysProcessController::class, 'vacancies']);
Route::put('/rds/job_vacancy', [RecruitDevSysProcessController::class, 'vacancyUpdate']);

// Candidates, recruitment process, C&B approval, onboarding
Route::get('/rds/candidate', [RecruitDevSysProcessController::class, 'candidates']);
Route::post('/rds/candidate', [RecruitDevSysProcessController::class, 'candidateStore']);
Route::put('/rds/candidate', [RecruitDevSysProcessController::class, 'candidateUpdate']);
Route::delete('/rds/candidate', [RecruitDevSysProcessController::class, 'candidateDestroy']);
Route::put('/rds/candidate/personal', [RecruitDevSysProcessController::class, 'candidatePersonal']);
Route::patch('/rds/candidate/action', [RecruitDevSysProcessController::class, 'candidateAction']);
Route::patch('/rds/candidate/stage', [RecruitDevSysProcessController::class, 'candidateStage']);
Route::get('/rds/cnb', [RecruitDevSysProcessController::class, 'cnb']);
Route::patch('/rds/cnb/decide', [RecruitDevSysProcessController::class, 'cnbDecide']);
Route::get('/rds/onboarding', [RecruitDevSysProcessController::class, 'onboarding']);
Route::patch('/rds/onboarding/accept', [RecruitDevSysProcessController::class, 'onboardingAccept']);
Route::patch('/rds/onboarding/letter', [RecruitDevSysProcessController::class, 'onboardingLetter']);

// Development
Route::get('/rds/pdr', [RecruitDevSysDevelopmentController::class, 'pdr']);
