<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Refresh Token GigsHub (SRS FR-05, FR-07, FR-09):
 * - format "{id_user}.{expired_unix}.{acak}" sehingga pemilik dan masa berlaku terbaca tanpa kolom tambahan;
 * - yang disimpan hanya hash bcrypt-nya di users.refresh_token_hash, jadi seluruh string (termasuk masa
 *   berlaku) ikut terverifikasi saat Hash::check;
 * - dirotasi setiap kali dipakai dan dicabut (NULL) saat logout.
 */
class RefreshTokenService
{
    public function issue(User $user): array
    {
        $expiresAt = now()->addDays((int) env('REFRESH_TOKEN_TTL_DAYS', 7));
        $token = $user->id_user.'.'.$expiresAt->timestamp.'.'.Str::random(40);

        $user->forceFill(['refresh_token_hash' => Hash::make($token)])->save();

        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    /** Mengembalikan pemilik token bila token valid, belum kedaluwarsa, dan masih aktif; selain itu null. */
    public function validate(string $token): ?User
    {
        $parts = explode('.', $token, 3);
        if (count($parts) !== 3 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
            return null;
        }
        [$userId, $expiresAt] = $parts;

        if (Carbon::createFromTimestamp((int) $expiresAt)->isPast()) {
            return null;
        }

        $user = User::find((int) $userId);
        if (! $user || ! $user->refresh_token_hash || ! Hash::check($token, $user->refresh_token_hash)) {
            return null;
        }

        return $user;
    }

    public function revoke(User $user): void
    {
        $user->forceFill(['refresh_token_hash' => null])->save();
    }
}
