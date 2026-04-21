<?php

use App\Enums\UserRole;
use App\Http\Controllers\Branch\CashMovementController;
use App\Http\Controllers\Branch\PosController;
use App\Http\Controllers\Branch\SaleController;
use App\Http\Controllers\Branch\ShiftController;
use App\Http\Controllers\Branch\SyncController as BranchSyncController;
use App\Http\Controllers\Central\MasterDataController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportsController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => config('pos.allow_self_registration') && Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::middleware(['mode:central', 'role:'.UserRole::SuperadminPusat->value])
        ->prefix('central')
        ->name('central.')
        ->group(function () {
            Route::get('/master-data', [MasterDataController::class, 'index'])->name('master-data');
            Route::post('/branches', [MasterDataController::class, 'storeBranch'])->name('branches.store');
            Route::put('/branches/{branch}', [MasterDataController::class, 'updateBranch'])->name('branches.update');
            Route::post('/categories', [MasterDataController::class, 'storeCategory'])->name('categories.store');
            Route::put('/categories/{category}', [MasterDataController::class, 'updateCategory'])->name('categories.update');
            Route::post('/products', [MasterDataController::class, 'storeProduct'])->name('products.store');
            Route::put('/products/{product}', [MasterDataController::class, 'updateProduct'])->name('products.update');
            Route::post('/users', [MasterDataController::class, 'storeUser'])->name('users.store');
            Route::put('/users/{user}', [MasterDataController::class, 'updateUser'])->name('users.update');
            Route::get('/reports', [ReportsController::class, 'central'])->name('reports');
            Route::get('/reports/export/{format}', [ReportsController::class, 'exportCentral'])->name('reports.export');
        });

    Route::middleware(['mode:branch', 'role:'.UserRole::SuperadminPusat->value.','.UserRole::ManagerCabang->value.','.UserRole::Kasir->value])
        ->prefix('branch')
        ->name('branch.')
        ->group(function () {
            Route::get('/pos', [PosController::class, 'index'])->name('pos');
            Route::get('/pos/catalog', [PosController::class, 'catalog'])->name('pos.catalog');
            Route::post('/shifts', [ShiftController::class, 'store'])->name('shifts.store');
            Route::post('/shifts/close', [ShiftController::class, 'close'])->name('shifts.close');
            Route::post('/cash-movements', [CashMovementController::class, 'store'])->name('cash-movements.store');
            Route::post('/sales', [SaleController::class, 'store'])->name('sales.store');
            Route::post('/sales/{sale}/void', [SaleController::class, 'void'])->name('sales.void');
            Route::post('/sync/run', [BranchSyncController::class, 'run'])->name('sync.run');
            Route::get('/reports', [ReportsController::class, 'branch'])->name('reports');
            Route::get('/reports/export/{format}', [ReportsController::class, 'exportBranch'])->name('reports.export');
            Route::get('/receipts/{sale}', [ReceiptController::class, 'show'])->name('receipts.show');
        });
});

require __DIR__.'/auth.php';
