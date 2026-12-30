<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\LineupController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrganizerOrderController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\TicketCategoryController;
use App\Http\Middleware\ExpireOverdueOrders;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
| REST API GigsHub (prefix /api). Daftar lengkap endpoint: SRS Subbab 4.4.
*/

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    // Maksimal 5 percobaan login per menit per alamat IP (NFR-16).
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('refresh', [AuthController::class, 'refresh']);

    Route::middleware('auth:api')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
    });
});

Route::middleware(['auth:api', ExpireOverdueOrders::class])->group(function () {
    // Event: katalog & detail untuk semua pengguna login, kelola event khusus Organizer (FR-11 s.d. FR-17).
    Route::get('events', [EventController::class, 'index']);
    // Didaftarkan sebelum events/{event} agar "filters" tidak dianggap sebagai id event.
    Route::get('events/filters', [EventController::class, 'filters']);
    Route::get('events/{event}', [EventController::class, 'show']);

    // Lineup: rundown untuk semua pengguna login (FR-21, FR-24).
    Route::get('events/{event}/lineups', [LineupController::class, 'index']);

    // Kategori tiket: daftar beserta status penjualan (FR-27, FR-30, FR-31).
    Route::get('events/{event}/ticket-categories', [TicketCategoryController::class, 'index']);

    // Pesanan tiket milik User login (FR-32 s.d. FR-39) dan ulasan event.
    Route::middleware('role:'.User::ROLE_USER)->group(function () {
        Route::get('orders', [OrderController::class, 'index']);
        Route::post('orders', [OrderController::class, 'store']);
        Route::get('orders/{order}', [OrderController::class, 'show']);
        Route::patch('orders/{order}/pay', [OrderController::class, 'pay']);
        Route::patch('orders/{order}/cancel', [OrderController::class, 'cancel']);
        Route::delete('orders/{order}', [OrderController::class, 'destroy']);

        // Ulasan event oleh pemilik tiket (FR-42 s.d. FR-47).
        Route::get('events/{event}/reviews', [ReviewController::class, 'index']);
        Route::post('events/{event}/reviews', [ReviewController::class, 'store']);
        Route::get('reviews/me', [ReviewController::class, 'mine']);
        Route::put('reviews/{review}', [ReviewController::class, 'update']);
        Route::delete('reviews/{review}', [ReviewController::class, 'destroy']);
    });

    Route::middleware('role:'.User::ROLE_ORGANIZER)->group(function () {
        Route::get('organizer/events', [EventController::class, 'mine']);
        Route::post('events', [EventController::class, 'store']);
        Route::put('events/{event}', [EventController::class, 'update']);
        Route::delete('events/{event}', [EventController::class, 'destroy']);

        // Kelola lineup pada event milik Organizer login (FR-19, FR-20, FR-22, FR-23).
        Route::post('events/{event}/lineups', [LineupController::class, 'store']);
        Route::put('lineups/{lineup}', [LineupController::class, 'update']);
        Route::delete('lineups/{lineup}', [LineupController::class, 'destroy']);

        // Kelola kategori tiket pada event milik Organizer login (FR-25, FR-26, FR-28, FR-29).
        Route::post('events/{event}/ticket-categories', [TicketCategoryController::class, 'store']);
        Route::put('ticket-categories/{category}', [TicketCategoryController::class, 'update']);
        Route::delete('ticket-categories/{category}', [TicketCategoryController::class, 'destroy']);

        // Ringkasan Dasbor Organizer: jumlah event, tiket terjual, pendapatan, dan check-in.
        Route::get('organizer/summary', [OrganizerOrderController::class, 'dashboard']);

        // Pesanan masuk dan check-in E-Ticket pada event milik Organizer login (FR-34, FR-40, FR-41).
        Route::get('organizer/events/{event}/orders', [OrganizerOrderController::class, 'index']);
        Route::patch('organizer/orders/check-in', [OrganizerOrderController::class, 'checkIn']);

        // Ulasan pada event milik Organizer login (FR-47).
        Route::get('organizer/events/{event}/reviews', [ReviewController::class, 'indexForOrganizer']);
    });
});
