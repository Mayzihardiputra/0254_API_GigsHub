<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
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
}
