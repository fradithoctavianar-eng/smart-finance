<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'apiLogin']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/profile', [ProfileController::class, 'update']);
    Route::get('/exchange-rate', [ProfileController::class, 'exchangeRate']);

    Route::post('/datasets/preview', [DatasetController::class, 'previewUpload']);
    Route::post('/datasets/analyze', [DatasetController::class, 'analyzeAndSave']);
    Route::post('/datasets/{id}/append', [DatasetController::class, 'appendTransactions']);
    Route::post('/datasets/simulate', [DatasetController::class, 'simulateDecisionSupport']);
    Route::get('/datasets', [DatasetController::class, 'listHistory']);
    Route::get('/datasets/{id}', [DatasetController::class, 'show']);
    Route::delete('/datasets/{id}', [DatasetController::class, 'destroy']);
});
