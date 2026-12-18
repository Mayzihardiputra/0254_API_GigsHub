<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Lineup */
class LineupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_lineup' => $this->id_lineup,
            'id_event' => $this->id_event,
            'nama_artis' => $this->nama_artis,
            'genre' => $this->genre,
            'panggung' => $this->panggung,
            'waktu_mulai' => $this->waktu_mulai?->format('Y-m-d H:i:s'),
            'waktu_selesai' => $this->waktu_selesai?->format('Y-m-d H:i:s'),
            'urutan_tampil' => $this->urutan_tampil,
            'deskripsi' => $this->deskripsi,
        ];
    }
}
