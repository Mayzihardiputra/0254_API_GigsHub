<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * Format respons JSON seragam: { success, message, data } atau { success, message, errors }.
 */
class ApiResponse
{
    public static function success(mixed $data = null, string $message = 'OK', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    /**
     * Respons daftar berhalaman (NFR-05): data = { items, current_page, last_page, per_page, total },
     * ditambah isi $extra bila ada.
     */
    public static function paginated(LengthAwarePaginator $paginator, array $items, string $message = 'OK', array $extra = []): JsonResponse
    {
        return self::success([
            'items' => $items,
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            ...$extra,
        ], $message);
    }

    public static function error(string $message, int $status, mixed $errors = null): JsonResponse
    {
        $body = ['success' => false, 'message' => $message];
        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status);
    }
}
