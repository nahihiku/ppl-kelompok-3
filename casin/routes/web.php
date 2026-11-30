<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StationController::class, 'home'])->name('home');
Route::get('/kendaraanku', [StationController::class, 'vehicles'])->name('vehicles.index');
Route::post('/kendaraanku', [StationController::class, 'storeUserVehicle'])->name('vehicles.store');
Route::post('/kendaraanku/active-selection', [StationController::class, 'syncActiveUserVehicles'])->name('vehicles.sync-active');
Route::put('/kendaraanku/{id}', [StationController::class, 'updateUserVehicle'])->name('vehicles.update');
Route::delete('/kendaraanku/{id}', [StationController::class, 'destroyUserVehicle'])->name('vehicles.destroy');
Route::post('/kendaraanku/{id}/active', [StationController::class, 'activateUserVehicle'])->name('vehicles.activate');

Route::get('/stasiun', [StationController::class, 'index'])->name('stations.index');
Route::get('/stasiun/{id}', [StationController::class, 'show'])->name('stations.show');
Route::post('/stasiun/{id}/lapor', [StationController::class, 'report'])->name('stations.report');
Route::post('/stasiun/{id}/ulasan', [StationController::class, 'storeReview'])->name('stations.reviews.store');
Route::put('/stasiun/{id}/ulasan/{reviewId}', [StationController::class, 'updateReview'])->name('stations.reviews.update');
Route::delete('/stasiun/{id}/ulasan/{reviewId}', [StationController::class, 'destroyReview'])->name('stations.reviews.destroy');
Route::post('/stasiun/{id}/favorit', [StationController::class, 'toggleFavorite'])->name('stations.favorite');

Route::middleware('auth')->group(function () {
    Route::get('/profil', [ProfileController::class, 'index'])->name('profile.index');
    Route::redirect('/profile', '/profil');
    Route::patch('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profil/kendaraan', [ProfileController::class, 'storeVehicles'])->name('profile.vehicles.store');
    Route::post('/profil/kendaraan/aktif', [ProfileController::class, 'syncActiveVehicles'])->name('profile.vehicles.activate');
    Route::delete('/profil/kendaraan/{id}', [ProfileController::class, 'destroyVehicle'])->name('profile.vehicles.destroy');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'createLogin'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'storeLogin'])
        ->middleware('throttle:10,1')->name('login.store');
    Route::get('/register', [AuthenticatedSessionController::class, 'createRegistration'])->name('register');
    Route::post('/register', [AuthenticatedSessionController::class, 'storeRegistration'])
        ->middleware('throttle:5,1')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'createForgotPassword'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'storeForgotPassword'])
        ->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'createResetPassword'])
        ->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'storeResetPassword'])
        ->middleware('throttle:5,1')->name('password.update');
    Route::get('/auth/google/redirect', [AuthenticatedSessionController::class, 'redirectToGoogle'])
        ->middleware('throttle:10,1')->name('google.redirect');
    Route::get('/auth/google/callback', [AuthenticatedSessionController::class, 'handleGoogleCallback'])
        ->name('google.callback');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')->name('logout');

Route::post('/auth/session-sync', [AuthenticatedSessionController::class, 'syncSession'])
    ->name('auth.session-sync');

Route::redirect('/admin/login', '/login')->name('filament.admin.auth.login');
