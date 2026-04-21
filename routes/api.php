<?php

use App\Http\Controllers\Api\SyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('sync')
    ->middleware('sync.token')
    ->group(function (): void {
        Route::post('/transactions', [SyncController::class, 'transactions'])->name('api.sync.transactions');
        Route::get('/master-data', [SyncController::class, 'masterData'])->name('api.sync.master-data');
        Route::get('/status', [SyncController::class, 'status'])->name('api.sync.status');
    });
