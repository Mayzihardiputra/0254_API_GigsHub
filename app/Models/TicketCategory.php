<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketCategory extends Model
{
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
}
