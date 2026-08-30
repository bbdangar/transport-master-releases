<?php

use App\Http\Controllers\BrokerAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Middleware\DashboardAccess;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware(DashboardAccess::class)->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('trading.dashboard');
    Route::get('/dashboard/signals', [DashboardController::class, 'signals'])->name('trading.signals');
    Route::post('/dashboard/auto-trading', [DashboardController::class, 'toggleAutoTrading'])
        ->name('trading.auto-trading');

    Route::get('/broker/upstox/redirect', [BrokerAuthController::class, 'redirect'])
        ->name('broker.upstox.redirect');
});

// Upstox posts the user back here; the code is single-use and the exchange
// requires the client secret, so this route is outside the dashboard gate.
Route::get('/broker/upstox/callback', [BrokerAuthController::class, 'callback'])
    ->name('broker.upstox.callback');
