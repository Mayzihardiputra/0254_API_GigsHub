<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Event extends Model
{
    public const DRAFT = 'DRAFT';
    public const PUBLISHED = 'PUBLISHED';
    public const SELESAI = 'SELESAI';
    public const DIBATALKAN = 'DIBATALKAN';

    public const STATUSES = [self::DRAFT, self::PUBLISHED, self::SELESAI, self::DIBATALKAN];

    /** Transisi status yang diizinkan (FR-15): DRAFT → PUBLISHED → SELESAI, atau PUBLISHED → DIBATALKAN. */
    public const STATUS_TRANSITIONS = [
        self::DRAFT => [self::DRAFT, self::PUBLISHED],
        self::PUBLISHED => [self::PUBLISHED, self::SELESAI, self::DIBATALKAN],
        self::SELESAI => [self::SELESAI],
        self::DIBATALKAN => [self::DIBATALKAN],
    ];

    protected $primaryKey = 'id_event';

    protected $fillable = [
        'id_organizer', 'judul', 'deskripsi', 'genre', 'nama_venue', 'kota', 'alamat_venue',
        'tanggal_mulai', 'tanggal_selesai', 'poster_url', 'status', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'datetime',
            'tanggal_selesai' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_organizer', 'id_user');
    }

    public function lineups(): HasMany
    {
        return $this->hasMany(Lineup::class, 'id_event', 'id_event');
    }

    public function ticketCategories(): HasMany
    {
        return $this->hasMany(TicketCategory::class, 'id_event', 'id_event');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'id_event', 'id_event');
    }

    /** Pesanan pada seluruh kategori tiket event ini (events → ticket_categories → orders). */
    public function orders(): HasManyThrough
    {
        return $this->hasManyThrough(
            Order::class, TicketCategory::class,
            'id_event', 'id_kategori_tiket', 'id_event', 'id_kategori_tiket'
        );
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $user->id_user === $this->id_organizer;
    }

    /** Event yang tampil di katalog: dipublikasikan dan belum berakhir, meskipun Organizer belum menandainya SELESAI. */
    public function scopeInCatalog(Builder $query): void
    {
        $query->where('is_active', true)
            ->where('status', self::PUBLISHED)
            ->where('tanggal_selesai', '>=', now());
    }

    /** Event DRAFT hanya terlihat oleh pemiliknya; status lain terlihat oleh semua pengguna login. */
    public function isVisibleTo(?User $user): bool
    {
        return $this->status !== self::DRAFT || $this->isOwnedBy($user);
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::STATUS_TRANSITIONS[$this->status] ?? [], true);
    }
}
