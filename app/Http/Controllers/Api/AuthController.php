<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RefreshRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\RefreshTokenService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly RefreshTokenService $refreshTokens)
    {
    }

    /** POST /api/auth/register (FR-01 s.d. FR-03) */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (User::where('email', $data['email'])->exists()) {
            return ApiResponse::error('Email sudah terdaftar.', 409);
        }

        $user = User::create([
            'nama' => $data['nama'],
            'email' => $data['email'],
            'password_hash' => $data['password'], // di-hash bcrypt otomatis oleh cast "hashed"
            'no_telepon' => $data['no_telepon'] ?? null,
            'role' => $data['role'],
        ]);

        return ApiResponse::success($this->userPayload($user), 'Registrasi berhasil, silakan login.', 201);
    }

    /** POST /api/auth/login (FR-04 s.d. FR-06) */
    public function login(LoginRequest $request): JsonResponse
    {
        $token = auth('api')->attempt($request->only('email', 'password'));

        if (! $token) {
            // Pesan sengaja umum agar tidak membocorkan email mana yang terdaftar (FR-06).
            return ApiResponse::error('Email atau kata sandi salah.', 401);
        }

        return ApiResponse::success($this->tokenPayload(auth('api')->user(), $token), 'Login berhasil.');
    }

    /** POST /api/auth/refresh (FR-07): rotasi Access Token dan Refresh Token. */
    public function refresh(RefreshRequest $request): JsonResponse
    {
        $user = $this->refreshTokens->validate((string) $request->input('refresh_token'));

        if (! $user) {
            return ApiResponse::error('Sesi berakhir, silakan login kembali.', 401);
        }

        $accessToken = auth('api')->login($user);

        return ApiResponse::success($this->tokenPayload($user, $accessToken), 'Token diperbarui.');
    }

    /** POST /api/auth/logout (FR-09): cabut Refresh Token dan masukkan Access Token ke blacklist. */
    public function logout(Request $request): JsonResponse
    {
        $this->refreshTokens->revoke($request->user('api'));
        auth('api')->logout();

        return ApiResponse::success(null, 'Logout berhasil.');
    }

    /** GET /api/auth/me: profil pengguna yang sedang login. */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success($this->userPayload($request->user('api')));
    }

    private function tokenPayload(User $user, string $accessToken): array
    {
        $refresh = $this->refreshTokens->issue($user);

        return [
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
            'refresh_token' => $refresh['token'],
            'refresh_expires_at' => $refresh['expires_at']->toIso8601String(),
            'user' => $this->userPayload($user),
        ];
    }

    private function userPayload(User $user): array
    {
        return [
            'id_user' => $user->id_user,
            'nama' => $user->nama,
            'email' => $user->email,
            'no_telepon' => $user->no_telepon,
            'role' => $user->role,
        ];
    }
}
