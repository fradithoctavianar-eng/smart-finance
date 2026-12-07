<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DatasetController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::prefix('app-api')->group(function () {
        Route::post('/datasets/preview', [DatasetController::class, 'previewUpload']);
        Route::post('/datasets/analyze', [DatasetController::class, 'analyzeAndSave']);
        Route::post('/datasets/{id}/append', [DatasetController::class, 'appendTransactions']);
        Route::post('/datasets/simulate', [DatasetController::class, 'simulateDecisionSupport']);
        Route::get('/datasets', [DatasetController::class, 'listHistory']);
        Route::get('/datasets/{id}', [DatasetController::class, 'show']);
        Route::delete('/datasets/{id}', [DatasetController::class, 'destroy']);
        Route::get('/exchange-rate', [ProfileController::class, 'exchangeRate']);
    });
});
