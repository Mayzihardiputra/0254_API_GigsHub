<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RBAC sisi server: contoh pemakaian ->middleware('role:ORGANIZER').
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user('api');

        if (! $user || ! in_array($user->role, $roles, true)) {
            return ApiResponse::error('Anda tidak memiliki akses ke fitur ini.', 403);
        }

        return $next($request);
    }
}
