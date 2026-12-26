<?php

namespace App\Services;

use App\Exceptions\OrderConflictException;
use App\Models\Event;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Seluruh perubahan status pesanan yang memengaruhi kuota tiket (FR-33, FR-35 s.d. FR-37, NFR-07).
 *
 * Setiap perubahan berjalan dalam transaksi dengan penguncian baris (SELECT ... FOR UPDATE). Urutan kunci
 * selalu pesanan dulu, baru kategori tiket, supaya dua proses tidak saling menunggu (deadlock).
 */
class OrderService
{
    public const BATAS_PEMBAYARAN_MENIT = 30;

    /** Membuat pesanan MENUNGGU_PEMBAYARAN dan langsung memesan kuotanya. */
    public function create(User $user, int $idKategoriTiket, int $jumlahTiket): Order
    {
        return DB::transaction(function () use ($user, $idKategoriTiket, $jumlahTiket) {
            // Dua pembeli tiket terakhir diproses bergantian, sehingga terjual tidak pernah melebihi kuota.
            $category = TicketCategory::query()->lockForUpdate()->findOrFail($idKategoriTiket);

            $this->ensureCanBeOrdered($category, $jumlahTiket);

            $order = Order::create([
                // Kode sementara; kode final memakai id_order sehingga dijamin unik.
                'kode_order' => Str::random(30),
                'id_user' => $user->id_user,
                'id_kategori_tiket' => $category->id_kategori_tiket,
                'jumlah_tiket' => $jumlahTiket,
                'harga_satuan' => $category->harga,
                'total_harga' => $jumlahTiket * $category->harga,
                'status_order' => Order::MENUNGGU_PEMBAYARAN,
                'batas_pembayaran' => now()->addMinutes(self::BATAS_PEMBAYARAN_MENIT),
            ]);
            $order->update(['kode_order' => sprintf('GH-%s-%04d', now()->format('Ymd'), $order->id_order)]);

            $category->increment('terjual', $jumlahTiket);

            return $order->refresh();
        });
    }

    /** Pembayaran simulasi: status menjadi LUNAS dan kode E-Ticket diterbitkan. */
    public function pay(Order $order): Order
    {
        $order = DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id_order);

            if ($order->isOverdue()) {
                $this->release($order, Order::KEDALUWARSA);
            }
            if ($order->status_order !== Order::MENUNGGU_PEMBAYARAN) {
                return $order;
            }

            if ($order->ticketCategory->event->status !== Event::PUBLISHED) {
                throw new OrderConflictException('Event sudah selesai atau dibatalkan sehingga pesanan tidak dapat dibayar.');
            }

            $order->update([
                'status_order' => Order::LUNAS,
                'tanggal_bayar' => now(),
                'kode_eticket' => $this->newETicketCode(),
            ]);

            return $order;
        });

        // Diperiksa setelah commit agar perubahan ke KEDALUWARSA tetap tersimpan.
        if (! $order->wasChanged('kode_eticket')) {
            throw new OrderConflictException(match ($order->status_order) {
                Order::KEDALUWARSA => 'Pesanan kedaluwarsa karena batas pembayaran sudah lewat.',
                Order::LUNAS => 'Pesanan sudah dibayar.',
                default => 'Pesanan sudah dibatalkan sehingga tidak dapat dibayar.',
            });
        }

        return $order;
    }

    /** Membatalkan pesanan yang belum dibayar dan mengembalikan kuotanya. */
    public function cancel(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id_order);

            if ($order->status_order !== Order::MENUNGGU_PEMBAYARAN) {
                throw new OrderConflictException(
                    'Pesanan tidak dapat dibatalkan karena sudah dibayar, dibatalkan, atau kedaluwarsa.'
                );
            }

            $this->release($order, Order::DIBATALKAN);

            return $order;
        });
    }

    /**
     * Check-in E-Ticket pada event milik Organizer (FR-40). Mengembalikan null bila kode tidak ditemukan pada
     * event miliknya, sehingga E-Ticket Organizer lain tidak bisa dibedakan dari kode yang salah.
     *
     * @param  int|null  $idEvent  event yang sedang dibuka; E-Ticket event lain ditolak agar tidak salah pintu
     */
    public function checkIn(User $organizer, string $kodeETicket, ?int $idEvent = null): ?Order
    {
        return DB::transaction(function () use ($organizer, $kodeETicket, $idEvent) {
            // Dikunci agar kode yang sama tidak bisa dipakai masuk di dua pintu secara bersamaan.
            $order = Order::query()->where('kode_eticket', $kodeETicket)->lockForUpdate()->first();
            $event = $order?->ticketCategory->event;

            if ($order === null || ! $event->isOwnedBy($organizer)) {
                return null;
            }

            if ($idEvent !== null && $event->id_event !== $idEvent) {
                throw new OrderConflictException("E-Ticket ini untuk event lain: {$event->judul}.");
            }
            if ($event->status === Event::DIBATALKAN) {
                throw new OrderConflictException('Event sudah dibatalkan sehingga check-in tidak dapat dilakukan.');
            }
            if ($order->status_order !== Order::LUNAS) {
                throw new OrderConflictException('Pesanan belum lunas sehingga check-in tidak dapat dilakukan.');
            }
            if ($order->status_checkin === Order::CHECKIN_SUDAH) {
                throw new OrderConflictException(
                    "E-Ticket sudah dipakai check-in pada {$order->waktu_checkin->format('d-m-Y H:i')}."
                );
            }

            $order->update(['status_checkin' => Order::CHECKIN_SUDAH, 'waktu_checkin' => now()]);

            return $order;
        });
    }

    /** Mengubah semua pesanan yang melewati batas pembayaran menjadi KEDALUWARSA (FR-37). */
    public function expireOverdue(): void
    {
        $ids = Order::query()->overdue()->pluck('id_order');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id) {
                // Diperiksa ulang setelah dikunci: pesanan bisa saja baru dibayar atau diproses permintaan lain.
                $order = Order::query()->overdue()->lockForUpdate()->find($id);

                if ($order !== null) {
                    $this->release($order, Order::KEDALUWARSA);
                }
            });
        }
    }

    /** Menutup pesanan yang belum dibayar dan mengembalikan kuota; dipanggil di dalam transaksi. */
    private function release(Order $order, string $status): void
    {
        $order->update(['status_order' => $status]);

        TicketCategory::query()->lockForUpdate()->findOrFail($order->id_kategori_tiket)
            ->decrement('terjual', $order->jumlah_tiket);
    }

    private function ensureCanBeOrdered(TicketCategory $category, int $jumlahTiket): void
    {
        $event = $category->event;

        if (! $event->is_active || $event->status !== Event::PUBLISHED) {
            throw new OrderConflictException('Tiket event ini tidak tersedia untuk dipesan.');
        }

        match ($category->statusPenjualan()) {
            TicketCategory::BELUM_DIJUAL => throw new OrderConflictException('Penjualan tiket kategori ini belum dibuka.'),
            TicketCategory::DITUTUP => throw new OrderConflictException('Penjualan tiket kategori ini sudah ditutup.'),
            TicketCategory::HABIS => throw new OrderConflictException('Tiket kategori ini sudah habis terjual.'),
            TicketCategory::DIJUAL => null,
        };

        if ($jumlahTiket > $category->maks_per_pesanan) {
            throw ValidationException::withMessages([
                'jumlah_tiket' => "Maksimal {$category->maks_per_pesanan} tiket per pesanan.",
            ]);
        }

        if ($jumlahTiket > $category->sisaKuota()) {
            throw new OrderConflictException("Kuota tiket tidak mencukupi. Sisa {$category->sisaKuota()} tiket.");
        }
    }

    /** Contoh: ETK-7F3A9C21. */
    private function newETicketCode(): string
    {
        do {
            $code = 'ETK-'.strtoupper(bin2hex(random_bytes(4)));
        } while (Order::query()->where('kode_eticket', $code)->exists());

        return $code;
    }
}
