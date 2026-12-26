<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    public const MENUNGGU_PEMBAYARAN = 'MENUNGGU_PEMBAYARAN';
    public const LUNAS = 'LUNAS';
    public const DIBATALKAN = 'DIBATALKAN';
    public const KEDALUWARSA = 'KEDALUWARSA';

    public const STATUSES = [self::MENUNGGU_PEMBAYARAN, self::LUNAS, self::DIBATALKAN, self::KEDALUWARSA];

    public const CHECKIN_BELUM = 'BELUM';
    public const CHECKIN_SUDAH = 'SUDAH';

    public const STATUSES_CHECKIN = [self::CHECKIN_BELUM, self::CHECKIN_SUDAH];

    protected $primaryKey = 'id_order';

    protected $fillable = [
        'kode_order', 'id_user', 'id_kategori_tiket', 'jumlah_tiket', 'harga_satuan', 'total_harga',
        'status_order', 'batas_pembayaran', 'tanggal_bayar', 'kode_eticket', 'status_checkin',
        'waktu_checkin', 'is_hidden',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_tiket' => 'integer',
            'harga_satuan' => 'decimal:2',
            'total_harga' => 'decimal:2',
            'batas_pembayaran' => 'datetime',
            'tanggal_bayar' => 'datetime',
            'waktu_checkin' => 'datetime',
            'is_hidden' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function ticketCategory(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'id_kategori_tiket', 'id_kategori_tiket');
    }

    /** Pesanan yang belum dibayar padahal batas pembayarannya sudah lewat (FR-37). */
    public function scopeOverdue(Builder $query): void
    {
        $query->where('status_order', self::MENUNGGU_PEMBAYARAN)->where('batas_pembayaran', '<=', now());
    }

    public function isOverdue(): bool
    {
        return $this->status_order === self::MENUNGGU_PEMBAYARAN && now()->greaterThanOrEqualTo($this->batas_pembayaran);
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $user->id_user === $this->id_user;
    }
}
