<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\Lineup;
use App\Models\Order;
use App\Models\Review;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data demo GigsHub, konsisten dengan kolom "Contoh Data" pada kamus data SRS.
 * Tanggal dibuat relatif terhadap hari seeder dijalankan supaya event dan periode penjualan
 * tiket selalu masih berlaku saat demo.
 *
 * Akun demo (kata sandi: password123):
 *  - organizer@gigshub.test (ORGANIZER)
 *  - budi@gmail.com          (USER)
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $organizer = User::create([
            'nama' => 'GigsHub Organizer',
            'email' => 'organizer@gigshub.test',
            'password_hash' => 'password123',
            'no_telepon' => '081200000001',
            'role' => User::ROLE_ORGANIZER,
        ]);

        $budi = User::create([
            'nama' => 'Budi Santoso',
            'email' => 'budi@gmail.com',
            'password_hash' => 'password123',
            'no_telepon' => '081234567890',
            'role' => User::ROLE_USER,
        ]);

        // Event utama: 3 minggu dari hari ini, pukul 18.00–23.00.
        $mulai = now()->addWeeks(3)->setTime(18, 0);
        $hari = $mulai->format('Y-m-d');

        $event = Event::create([
            'id_organizer' => $organizer->id_user,
            'judul' => 'Jakarta Rock Night 2026',
            'deskripsi' => 'Konser rock tahunan dengan band lokal terbaik.',
            'genre' => 'Rock',
            'nama_venue' => 'Istora Senayan',
            'kota' => 'Jakarta',
            'alamat_venue' => 'Jl. Pintu Satu Senayan, Jakarta Pusat',
            'tanggal_mulai' => $mulai,
            'tanggal_selesai' => $mulai->copy()->setTime(23, 0),
            'poster_url' => 'https://img.gigshub.id/poster/1.jpg',
            'status' => Event::PUBLISHED,
        ]);

        Event::create([
            'id_organizer' => $organizer->id_user,
            'judul' => 'Bandung Jazz Evening',
            'deskripsi' => 'Malam jazz santai bersama musisi jazz Bandung.',
            'genre' => 'Jazz',
            'nama_venue' => 'Sabuga ITB',
            'kota' => 'Bandung',
            'alamat_venue' => 'Jl. Tamansari No. 73, Bandung',
            'tanggal_mulai' => now()->addWeeks(5)->setTime(19, 0),
            'tanggal_selesai' => now()->addWeeks(5)->setTime(22, 30),
            'status' => Event::DRAFT,
        ]);

        foreach ([
            ['The Upstairs', 'New Wave', '18:30', '19:30', 1],
            ['Burgerkill', 'Metal', '19:45', '20:45', 2],
            ['Seringai', 'Metal', '21:00', '22:00', 3],
        ] as [$artis, $genre, $jamMulai, $jamSelesai, $urutan]) {
            Lineup::create([
                'id_event' => $event->id_event,
                'nama_artis' => $artis,
                'genre' => $genre,
                'panggung' => 'Main Stage',
                'waktu_mulai' => "$hari $jamMulai:00",
                'waktu_selesai' => "$hari $jamSelesai:00",
                'urutan_tampil' => $urutan,
            ]);
        }

        // Penjualan dibuka seminggu lalu dan ditutup sehari sebelum event.
        $kategori = [];
        foreach ([
            ['Presale', 250000, 300, 'Harga khusus pembelian awal.'],
            ['VIP', 750000, 200, 'Area depan panggung dan merchandise.'],
            ['Regular', 400000, 1000, 'Area festival.'],
        ] as [$nama, $harga, $kuota, $deskripsi]) {
            $kategori[$nama] = TicketCategory::create([
                'id_event' => $event->id_event,
                'nama_kategori' => $nama,
                'harga' => $harga,
                'kuota' => $kuota,
                'maks_per_pesanan' => $nama === 'VIP' ? 4 : 5,
                'mulai_jual' => now()->subWeek()->setTime(10, 0),
                'akhir_jual' => $mulai->copy()->subDay()->setTime(23, 59),
                'deskripsi' => $deskripsi,
            ]);
        }

        $vip = $kategori['VIP'];
        $tanggalBayar = now()->subDays(2)->setTime(13, 12, 45);
        Order::create([
            'kode_order' => 'GH-'.$tanggalBayar->format('Ymd').'-0001',
            'id_user' => $budi->id_user,
            'id_kategori_tiket' => $vip->id_kategori_tiket,
            'jumlah_tiket' => 2,
            'harga_satuan' => $vip->harga,
            'total_harga' => 2 * $vip->harga,
            'status_order' => Order::LUNAS,
            'batas_pembayaran' => $tanggalBayar->copy()->setTime(13, 30),
            'tanggal_bayar' => $tanggalBayar,
            'kode_eticket' => 'ETK-7F3A9C21',
        ]);
        $vip->increment('terjual', 2);

        Review::create([
            'id_user' => $budi->id_user,
            'id_event' => $event->id_event,
            'rating' => 5,
            'komentar' => 'Konsernya seru, sound system mantap!',
        ]);

        $this->call(DemoEventSeeder::class);
    }
}
