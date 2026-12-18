<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\TicketCategory */
class TicketCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_kategori_tiket' => $this->id_kategori_tiket,
            'id_event' => $this->id_event,
            'nama_kategori' => $this->nama_kategori,
            'harga' => (float) $this->harga,
            'kuota' => $this->kuota,
            'terjual' => $this->terjual,
            'sisa_kuota' => $this->sisaKuota(),
            'maks_per_pesanan' => $this->maks_per_pesanan,
            'mulai_jual' => $this->mulai_jual?->format('Y-m-d H:i:s'),
            'akhir_jual' => $this->akhir_jual?->format('Y-m-d H:i:s'),
            'deskripsi' => $this->deskripsi,
            'is_active' => $this->is_active,
            // Label untuk tombol Beli (FR-31): BELUM_DIJUAL, DIJUAL, HABIS, atau DITUTUP.
            'status_penjualan' => $this->statusPenjualan(),
        ];
    }
}
