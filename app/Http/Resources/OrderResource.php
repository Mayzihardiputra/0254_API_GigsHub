<?php

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Data pesanan beserta ringkasan kategori tiket dan event, cukup untuk kartu riwayat maupun E-Ticket.
 *
 * @mixin \App\Models\Order
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $category = $this->ticketCategory;
        $event = $category->event;

        return [
            'id_order' => $this->id_order,
            'kode_order' => $this->kode_order,
            'jumlah_tiket' => $this->jumlah_tiket,
            'harga_satuan' => (float) $this->harga_satuan,
            'total_harga' => (float) $this->total_harga,
            'status_order' => $this->status_order,
            'batas_pembayaran' => $this->batas_pembayaran->format('Y-m-d H:i:s'),
            // Hitung mundur dihitung server agar tetap benar walau jam HP berbeda; 0 bila tidak menunggu pembayaran.
            'sisa_detik_pembayaran' => $this->status_order === Order::MENUNGGU_PEMBAYARAN
                ? max(0, (int) now()->diffInSeconds($this->batas_pembayaran))
                : 0,
            'tanggal_bayar' => $this->tanggal_bayar?->format('Y-m-d H:i:s'),
            'kode_eticket' => $this->kode_eticket,
            'status_checkin' => $this->status_checkin,
            'waktu_checkin' => $this->waktu_checkin?->format('Y-m-d H:i:s'),
            'tanggal_pesan' => $this->created_at?->format('Y-m-d H:i:s'),
            // Hanya disertakan untuk Organizer (daftar pesanan event dan hasil check-in).
            'nama_pemesan' => $this->whenLoaded('user', fn () => $this->user->nama),
            'kategori_tiket' => [
                'id_kategori_tiket' => $category->id_kategori_tiket,
                'nama_kategori' => $category->nama_kategori,
            ],
            'event' => [
                'id_event' => $event->id_event,
                'judul' => $event->judul,
                'nama_venue' => $event->nama_venue,
                'kota' => $event->kota,
                'alamat_venue' => $event->alamat_venue,
                'tanggal_mulai' => $event->tanggal_mulai->format('Y-m-d H:i:s'),
                'tanggal_selesai' => $event->tanggal_selesai->format('Y-m-d H:i:s'),
                'poster_url' => $event->poster_url,
                'status' => $event->status,
            ],
        ];
    }
}
