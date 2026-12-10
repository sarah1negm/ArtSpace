<?php

use App\Http\Controllers\AccountingBudgetController;
use App\Http\Controllers\AccountingDashboardController;
use App\Http\Controllers\AccountingPayoutController;
use App\Http\Controllers\AccountingPayrollController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\StudentArtworkController;
use App\Http\Controllers\StudentPortalController;
use App\Http\Middleware\RequireAccounting;
use App\Http\Middleware\RequireStudent;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['service' => 'Queens Art API']));

Route::prefix('api/auth')->middleware('cache.headers:no_store')->group(function () {
    Route::get('session', [SessionController::class, 'show']);
    Route::post('session', [SessionController::class, 'login'])->middleware('throttle:8,1');
    Route::delete('session', [SessionController::class, 'logout']);
    Route::post('register', [SessionController::class, 'register'])->middleware('throttle:8,1');
    Route::patch('profile', [SessionController::class, 'updateProfile'])->middleware('auth:web');
});

Route::prefix('api')->group(function () {
    Route::prefix('cart')->middleware('cache.headers:no_store')->group(function () {
        Route::get('/', [MarketplaceController::class, 'show']);
        Route::post('items', [MarketplaceController::class, 'add']);
        Route::patch('items/{id}', [MarketplaceController::class, 'update'])->whereUuid('id');
        Route::delete('items/{id}', [MarketplaceController::class, 'remove'])->whereUuid('id');
        Route::delete('/', [MarketplaceController::class, 'clear']);
        Route::post('checkout', [MarketplaceController::class, 'checkout'])
            ->middleware(['auth:web', 'throttle:20,1']);
    });
    Route::get('artworks', [StudentArtworkController::class, 'catalogue']);
    Route::get('artwork-images/{filename}', [StudentArtworkController::class, 'image'])
        ->where('filename', '[A-Za-z0-9]+\.(jpg|jpeg|png|webp|gif)');

    Route::prefix('student')->middleware(['auth:web', RequireStudent::class, 'cache.headers:no_store'])->group(function () {
        Route::get('dashboard', [StudentPortalController::class, 'dashboard']);
        Route::get('fees', [StudentPortalController::class, 'fees']);
        Route::get('invoices', [StudentPortalController::class, 'invoices']);
        Route::post('invoices', [StudentPortalController::class, 'createInvoice']);
        Route::get('invoices/{id}', [StudentPortalController::class, 'invoice'])->whereNumber('id');
        Route::post('invoices/{id}/payments', [StudentPortalController::class, 'pay'])->whereNumber('id');
        Route::get('sales', [StudentPortalController::class, 'sales']);
        Route::get('artworks', [StudentArtworkController::class, 'index']);
        Route::post('artworks', [StudentArtworkController::class, 'store']);
        Route::patch('artworks/{id}', [StudentArtworkController::class, 'update'])->whereUuid('id');
        Route::delete('artworks/{id}', [StudentArtworkController::class, 'destroy'])->whereUuid('id');
    });

    // Accountant/admin only. Every figure comes from App\Services\AccountingLedger.
    Route::prefix('accounting')->middleware(['auth:web', RequireAccounting::class, 'cache.headers:no_store'])->group(function () {
        Route::get('dashboard', AccountingDashboardController::class);

        Route::get('payroll', [AccountingPayrollController::class, 'index']);
        Route::post('payroll/staff', [AccountingPayrollController::class, 'storeStaff']);
        Route::patch('payroll/staff/{id}', [AccountingPayrollController::class, 'updateStaff'])->whereNumber('id');
        Route::delete('payroll/staff/{id}', [AccountingPayrollController::class, 'destroyStaff'])->whereNumber('id');
        Route::post('payroll/staff/{id}/adjustments', [AccountingPayrollController::class, 'storeAdjustment'])->whereNumber('id');
        Route::patch('payroll/adjustments/{id}', [AccountingPayrollController::class, 'updateAdjustment'])->whereNumber('id');
        Route::delete('payroll/adjustments/{id}', [AccountingPayrollController::class, 'destroyAdjustment'])->whereNumber('id');
        Route::get('payroll/reports', [AccountingPayrollController::class, 'reports']);
        Route::post('payroll/reports', [AccountingPayrollController::class, 'storeReport'])->middleware('throttle:30,1');
        Route::get('payroll/reports/{month}', [AccountingPayrollController::class, 'showReport'])
            ->where('month', '\d{4}-(0[1-9]|1[0-2])');

        Route::get('payouts', [AccountingPayoutController::class, 'index']);
        Route::post('payouts/process', [AccountingPayoutController::class, 'process']);
        Route::post('payouts/{id}/pay', [AccountingPayoutController::class, 'pay'])->whereNumber('id');

        Route::get('budget', [AccountingBudgetController::class, 'index']);
        Route::post('budget/entries', [AccountingBudgetController::class, 'store']);
        Route::patch('budget/entries/{id}', [AccountingBudgetController::class, 'update'])->whereNumber('id');
        Route::delete('budget/entries/{id}', [AccountingBudgetController::class, 'destroy'])->whereNumber('id');
    });
});
