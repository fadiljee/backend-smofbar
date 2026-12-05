<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\EvaluationController;
use App\Http\Controllers\Api\LinkController;
use App\Http\Controllers\Api\NewsController;
use App\Http\Controllers\Api\PageController;
use App\Http\Controllers\Api\PasswordResetController;
use Illuminate\Support\Facades\Route;

// Tanpa login
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Hanya jika AUTH_ONBOARDING=email
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');

// Wajib login
Route::middleware(['auth:sanctum', 'usable'])->group(function () {
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::put('/password', [AuthController::class, 'changePassword'])->name('password.change');

    // Konten (baca)
    Route::get('/pages', [PageController::class, 'index']);
    Route::get('/pages/{slug}', [PageController::class, 'show']);
    Route::get('/news', [NewsController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/news/archive', [NewsController::class, 'archive'])->middleware('throttle:30,1');
    Route::get('/news/{news}', [NewsController::class, 'show']);
    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::post('/evaluations', [EvaluationController::class, 'store']);

    // Konten (tulis): dicek Policy per tim di dalam controller
    Route::apiResource('links', LinkController::class)->except(['index', 'show']);
});
