<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DosenController;
use App\Http\Controllers\Api\PengajuanController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/dosens', [DosenController::class, 'index']);
    Route::get('/dosens/{dosen}', [DosenController::class, 'show']);

    Route::get('/pengajuans', [PengajuanController::class, 'index']);
    Route::get('/pengajuans/{pengajuan}', [PengajuanController::class, 'show']);
});
