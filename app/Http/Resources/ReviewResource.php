<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Review */
class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_review' => $this->id_review,
            'id_event' => $this->id_event,
            'rating' => $this->rating,
            'komentar' => $this->komentar,
            'nama_pengulas' => $this->user->nama,
            'tanggal_ulasan' => $this->created_at?->format('Y-m-d H:i:s'),
            // Hanya disertakan pada Ulasan Saya, karena daftar itu memuat ulasan dari banyak event.
            'event' => $this->whenLoaded('event', fn () => [
                'id_event' => $this->event->id_event,
                'judul' => $this->event->judul,
                'kota' => $this->event->kota,
                'tanggal_mulai' => $this->event->tanggal_mulai->format('Y-m-d H:i:s'),
                'poster_url' => $this->event->poster_url,
            ]),
        ];
    }
}
