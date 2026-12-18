<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Data event untuk daftar dan detail. Relasi (organizer, lineups, ticket_categories)
 * hanya disertakan bila sudah di-load, yaitu pada endpoint detail.
 *
 * @mixin \App\Models\Event
 */
class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_event' => $this->id_event,
            'id_organizer' => $this->id_organizer,
            'judul' => $this->judul,
            'deskripsi' => $this->deskripsi,
            'genre' => $this->genre,
            'nama_venue' => $this->nama_venue,
            'kota' => $this->kota,
            'alamat_venue' => $this->alamat_venue,
            'tanggal_mulai' => $this->tanggal_mulai?->format('Y-m-d H:i:s'),
            'tanggal_selesai' => $this->tanggal_selesai?->format('Y-m-d H:i:s'),
            'poster_url' => $this->poster_url,
            'status' => $this->status,
            // Agregat dari withMin/withAvg/withCount; null bila belum ada kategori tiket atau ulasan.
            'harga_mulai' => $this->harga_mulai !== null ? (float) $this->harga_mulai : null,
            'rating_rata_rata' => $this->rating_rata_rata !== null ? round((float) $this->rating_rata_rata, 1) : null,
            'jumlah_ulasan' => (int) ($this->jumlah_ulasan ?? 0),
            'organizer' => $this->whenLoaded('organizer', fn () => [
                'id_user' => $this->organizer->id_user,
                'nama' => $this->organizer->nama,
            ]),
            'lineups' => LineupResource::collection($this->whenLoaded('lineups')),
            'ticket_categories' => TicketCategoryResource::collection($this->whenLoaded('ticketCategories')),
        ];
    }
}
