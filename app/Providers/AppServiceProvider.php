<?php

namespace App\Providers;

use App\Models\Event;
use App\Models\Lineup;
use App\Models\TicketCategory;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // {event} pada route hanya menemukan event yang belum di-soft-delete (is_active = TRUE);
        // event yang sudah dihapus menghasilkan 404 "Data tidak ditemukan." (NFR-09).
        Route::bind('event', fn (string $value) => Event::whereKey($value)->where('is_active', true)->firstOrFail());

        // Lineup milik event yang sudah di-soft-delete juga dianggap tidak ada.
        Route::bind('lineup', fn (string $value) => Lineup::whereKey($value)
            ->whereHas('event', fn ($q) => $q->where('is_active', true))
            ->with('event')
            ->firstOrFail());

        Route::bind('category', fn (string $value) => TicketCategory::whereKey($value)
            ->whereHas('event', fn ($q) => $q->where('is_active', true))
            ->with('event')
            ->firstOrFail());
    }
}
