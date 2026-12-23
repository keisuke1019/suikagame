<?php

use App\Http\Controllers\Admin\MenuItemController as AdminMenuItemController;
use App\Http\Controllers\Admin\ReservationController as AdminReservationController;
use App\Http\Controllers\Auth\AuthenticatedController;
use App\Http\Controllers\Auth\RegisteredController;
use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\ReservationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 食堂の注文予約システム
|--------------------------------------------------------------------------
| /menu      : 公開メニュー一覧
| /          : 自分の予約一覧（要認証）
| /admin/*   : 管理者のみ
*/

Route::get('/menu', [MenuItemController::class, 'index'])->name('menu.index');

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [RegisteredController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredController::class, 'store']);

    Route::get('/login', [AuthenticatedController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedController::class, 'destroy'])->name('logout');

    Route::get('/', [ReservationController::class, 'index'])->name('reservations.index');
    Route::get('/reservations/create', [ReservationController::class, 'create'])->name('reservations.create');
    Route::get('/reservations/availability', [ReservationController::class, 'availability'])->name('reservations.availability');
    Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
    Route::get('/reservations/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');
    Route::post('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');

    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/reservations', [AdminReservationController::class, 'index'])->name('reservations.index');
        Route::post('/reservations/{reservation}/status', [AdminReservationController::class, 'updateStatus'])->name('reservations.status');
        Route::resource('/menu-items', AdminMenuItemController::class)->except('show');
    });
});

