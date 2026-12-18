<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketCategory extends Model
{
    public const BELUM_DIJUAL = 'BELUM_DIJUAL';
    public const DIJUAL = 'DIJUAL';
    public const HABIS = 'HABIS';
    public const DITUTUP = 'DITUTUP';

    public const STATUS_PENJUALAN = [self::BELUM_DIJUAL, self::DIJUAL, self::HABIS, self::DITUTUP];

    protected $table = 'ticket_categories';

    protected $primaryKey = 'id_kategori_tiket';

    protected $fillable = [
        'id_event', 'nama_kategori', 'harga', 'kuota', 'terjual', 'maks_per_pesanan',
        'mulai_jual', 'akhir_jual', 'deskripsi', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'harga' => 'decimal:2',
            'kuota' => 'integer',
            'terjual' => 'integer',
            'maks_per_pesanan' => 'integer',
            'mulai_jual' => 'datetime',
            'akhir_jual' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'id_event', 'id_event');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'id_kategori_tiket', 'id_kategori_tiket');
    }

    public function sisaKuota(): int
    {
        return max(0, $this->kuota - $this->terjual);
    }

    /** Label status penjualan (SRS Fitur 4): BELUM_DIJUAL, DIJUAL, HABIS, atau DITUTUP. */
    public function statusPenjualan(): string
    {
        $now = now();

        return match (true) {
            ! $this->is_active || $now->greaterThan($this->akhir_jual) => self::DITUTUP,
            $this->terjual >= $this->kuota => self::HABIS,
            $now->lessThan($this->mulai_jual) => self::BELUM_DIJUAL,
            default => self::DIJUAL,
        };
    }
}
