<?php

namespace App\Http\Middleware;

use App\Services\OrderService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memproses pesanan yang melewati batas pembayaran sebelum data dibaca atau diubah (FR-37), sehingga status
 * pesanan dan sisa kuota selalu benar tanpa harus menjalankan Laravel Scheduler.
 */
class ExpireOverdueOrders
{
    public function __construct(private readonly OrderService $orders) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->orders->expireOverdue();

        return $next($request);
    }
}
