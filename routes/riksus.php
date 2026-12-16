<?php

use App\Http\Controllers\Riksus\DashboardController;
use App\Http\Controllers\Riksus\IocController;
use App\Http\Controllers\Riksus\LoginController;
use Illuminate\Support\Facades\Route;

/*
 * Portal Audit Khusus (Riksus): tersembunyi, tidak ditautkan dari portal Reguler (kecuali tombol Ctrl+Alt+K
 * untuk akun ber-Akses Riksus). Batas menu per mode diatur App\Http\Middleware\PortalGuard.
 */
Route::prefix('riksus')->name('riksus.')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::get('/login/microsoft', [LoginController::class, 'microsoft'])->name('login.microsoft');
    Route::post('/login', [LoginController::class, 'store'])->middleware(['password.login', 'throttle:10,1'])->name('login.store');

    Route::middleware('auth')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/ioc', IocController::class)->name('ioc.index');
    });
});
