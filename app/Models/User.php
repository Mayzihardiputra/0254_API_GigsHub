<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory;

    public const ROLE_USER = 'USER';
    public const ROLE_ORGANIZER = 'ORGANIZER';

    protected $primaryKey = 'id_user';

    protected $fillable = ['nama', 'email', 'password_hash', 'no_telepon', 'role'];

    protected $hidden = ['password_hash', 'refresh_token_hash'];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
        ];
    }

    /** Laravel membaca kata sandi dari kolom password_hash (bukan kolom default "password"). */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /** Tabel users tidak memiliki kolom remember_token (autentikasi memakai JWT). */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    /** Klaim role disertakan di Access Token agar klien dapat mengarahkan navigasi sesuai peran. */
    public function getJWTCustomClaims(): array
    {
        return ['role' => $this->role];
    }

    public function isOrganizer(): bool
    {
        return $this->role === self::ROLE_ORGANIZER;
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'id_organizer', 'id_user');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'id_user', 'id_user');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'id_user', 'id_user');
    }
}
