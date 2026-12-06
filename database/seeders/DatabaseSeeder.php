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

        $event = Event::create([
            'id_organizer' => $organizer->id_user,
            'judul' => 'Jakarta Rock Night 2026',
            'deskripsi' => 'Konser rock tahunan dengan band lokal terbaik.',
            'genre' => 'Rock',
            'nama_venue' => 'Istora Senayan',
            'kota' => 'Jakarta',
            'alamat_venue' => 'Jl. Pintu Satu Senayan, Jakarta Pusat',
            'tanggal_mulai' => '2026-12-20 18:00:00',
            'tanggal_selesai' => '2026-12-20 23:00:00',
            'poster_url' => 'https://img.gigshub.id/poster/1.jpg',
            'status' => 'PUBLISHED',
        ]);

        Event::create([
            'id_organizer' => $organizer->id_user,
            'judul' => 'Bandung Jazz Evening',
            'deskripsi' => 'Malam jazz santai bersama musisi jazz Bandung.',
            'genre' => 'Jazz',
            'nama_venue' => 'Sabuga ITB',
            'kota' => 'Bandung',
            'alamat_venue' => 'Jl. Tamansari No. 73, Bandung',
            'tanggal_mulai' => '2027-01-15 19:00:00',
            'tanggal_selesai' => '2027-01-15 22:30:00',
            'status' => 'DRAFT',
        ]);

        foreach ([
            ['The Upstairs', 'New Wave', '2026-12-20 18:30:00', '2026-12-20 19:30:00', 1],
            ['Burgerkill', 'Metal', '2026-12-20 19:45:00', '2026-12-20 20:45:00', 2],
            ['Seringai', 'Metal', '2026-12-20 21:00:00', '2026-12-20 22:00:00', 3],
        ] as [$artis, $genre, $mulai, $selesai, $urutan]) {
            Lineup::create([
                'id_event' => $event->id_event,
                'nama_artis' => $artis,
                'genre' => $genre,
                'panggung' => 'Main Stage',
                'waktu_mulai' => $mulai,
                'waktu_selesai' => $selesai,
                'urutan_tampil' => $urutan,
            ]);
        }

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
                'mulai_jual' => '2026-11-25 10:00:00',
                'akhir_jual' => '2026-12-19 23:59:00',
                'deskripsi' => $deskripsi,
            ]);
        }

        $vip = $kategori['VIP'];
        Order::create([
            'kode_order' => 'GH-20261201-0001',
            'id_user' => $budi->id_user,
            'id_kategori_tiket' => $vip->id_kategori_tiket,
            'jumlah_tiket' => 2,
            'harga_satuan' => $vip->harga,
            'total_harga' => 2 * $vip->harga,
            'status_order' => Order::LUNAS,
            'batas_pembayaran' => '2026-12-01 13:30:00',
            'tanggal_bayar' => '2026-12-01 13:12:45',
            'kode_eticket' => 'ETK-7F3A9C21',
        ]);
        $vip->increment('terjual', 2);

        Review::create([
            'id_user' => $budi->id_user,
            'id_event' => $event->id_event,
            'rating' => 5,
            'komentar' => 'Konsernya seru, sound system mantap!',
        ]);
    }
}
