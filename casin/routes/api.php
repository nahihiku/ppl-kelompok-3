<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - CasIn.id
|--------------------------------------------------------------------------
|
| [BE-02] Endpoint API Registrasi & Login (Hashing password & Sanctum Token)
| [BE-03] Integrasi Google OAuth (Laravel Socialite)
|
*/

// [KF-U05 & KT-04] Public Interactive Map Stations Directory & Reviews Endpoints
Route::get('/stations', [StationController::class, 'apiIndex'])
    ->name('api.stations.index');
Route::get('/stations/{id}', [StationController::class, 'apiShow'])
    ->name('api.stations.show');
Route::get('/stations/{id}/reviews', [StationController::class, 'apiReviews'])
    ->name('api.stations.reviews.index');

// [BE-02] Public Authentication Routes
Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:10,1')
    ->name('api.register');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:10,1')
    ->name('api.login');

// [BE-03] Google OAuth Routes (Laravel Socialite)
Route::prefix('auth/google')->group(function () {
    Route::get('/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:15,1')
        ->name('api.google.redirect');

    Route::get('/callback', [GoogleAuthController::class, 'callback'])
        ->name('api.google.callback');

    Route::post('/', [GoogleAuthController::class, 'loginWithToken'])
        ->middleware('throttle:15,1')
        ->name('api.google.token');
});

// Protected routes (Sanctum Token)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'me'])->name('api.user');
    Route::get('/me', [AuthController::class, 'me'])->name('api.me');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('api.profile.update');
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');

    // User vehicles (multi-select & active sync)
    Route::get('/user/vehicles', [StationController::class, 'vehicles'])->name('api.user.vehicles.index');
    Route::post('/user/vehicles', [ProfileController::class, 'storeVehicles'])->name('api.user.vehicles.store');
    Route::post('/user/vehicles/active', [ProfileController::class, 'syncActiveVehicles'])->name('api.user.vehicles.activate');
    Route::delete('/user/vehicles/{id}', [ProfileController::class, 'destroyVehicle'])->name('api.user.vehicles.destroy');

    // Station reviews & favorites
    Route::post('/stations/{id}/reviews', [StationController::class, 'storeReview'])->name('api.stations.reviews.store');
    Route::put('/stations/{id}/reviews/{reviewId}', [StationController::class, 'updateReview'])->name('api.stations.reviews.update');
    Route::delete('/stations/{id}/reviews/{reviewId}', [StationController::class, 'destroyReview'])->name('api.stations.reviews.destroy');
    Route::post('/stations/{id}/favorite', [StationController::class, 'toggleFavorite'])->name('api.stations.favorite');
    Route::get('/user/favorites', [StationController::class, 'apiUserFavorites'])->name('api.user.favorites');
});
