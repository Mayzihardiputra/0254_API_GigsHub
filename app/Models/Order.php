<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    public const MENUNGGU_PEMBAYARAN = 'MENUNGGU_PEMBAYARAN';
    public const LUNAS = 'LUNAS';
    public const DIBATALKAN = 'DIBATALKAN';
    public const KEDALUWARSA = 'KEDALUWARSA';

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
}
