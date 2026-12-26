<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;

/** Aturan bisnis pesanan dilanggar (kuota, periode jual, atau status); dirender sebagai HTTP 409. */
class OrderConflictException extends Exception
{
    public function render(): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), 409);
    }

    /** Pelanggaran aturan bisnis adalah kejadian normal, jadi tidak perlu dicatat ke log error. */
    public function report(): bool
    {
        return true;
    }
}
