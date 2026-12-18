<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\LineupController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
| REST API GigsHub (prefix /api). Daftar lengkap endpoint: SRS Subbab 4.4.
*/

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('refresh', [AuthController::class, 'refresh']);

    Route::middleware('auth:api')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
    });
});

Route::middleware('auth:api')->group(function () {
    // Event: katalog & detail untuk semua pengguna login, kelola event khusus Organizer (FR-11 s.d. FR-17).
    Route::get('events', [EventController::class, 'index']);
    Route::get('events/{event}', [EventController::class, 'show']);

    // Lineup: rundown untuk semua pengguna login (FR-21, FR-24).
    Route::get('events/{event}/lineups', [LineupController::class, 'index']);

    Route::middleware('role:'.User::ROLE_ORGANIZER)->group(function () {
        Route::get('organizer/events', [EventController::class, 'mine']);
        Route::post('events', [EventController::class, 'store']);
        Route::put('events/{event}', [EventController::class, 'update']);
        Route::delete('events/{event}', [EventController::class, 'destroy']);

        // Kelola lineup pada event milik Organizer login (FR-19, FR-20, FR-22, FR-23).
        Route::post('events/{event}/lineups', [LineupController::class, 'store']);
        Route::put('lineups/{lineup}', [LineupController::class, 'update']);
        Route::delete('lineups/{lineup}', [LineupController::class, 'destroy']);
    });
});
