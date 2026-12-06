<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lineup extends Model
{
    protected $primaryKey = 'id_lineup';

    protected $fillable = [
        'id_event', 'nama_artis', 'genre', 'panggung', 'waktu_mulai', 'waktu_selesai', 'urutan_tampil', 'deskripsi',
    ];

    protected function casts(): array
    {
        return [
            'waktu_mulai' => 'datetime',
            'waktu_selesai' => 'datetime',
            'urutan_tampil' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'id_event', 'id_event');
    }
}
