<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Event PUBLISHED tambahan agar katalog, pencarian, dan filter genre/kota punya variasi data saat demo.
 *
 * Aman dijalankan berulang pada database yang sudah berisi data
 * (php artisan db:seed --class=DemoEventSeeder): event dengan judul yang sama tidak dibuat dua kali.
 */
class DemoEventSeeder extends Seeder
{
    public function run(): void
    {
        $organizer = User::where('email', 'organizer@gigshub.test')->first();
        if (! $organizer) {
            $this->command?->warn('Akun organizer@gigshub.test belum ada; DemoEventSeeder dilewati.');

            return;
        }

        $this->createEvent($organizer, [
            'judul' => 'Surabaya Pop Fest',
            'deskripsi' => 'Festival musik pop dengan penyanyi papan atas tanah air.',
            'genre' => 'Pop',
            'nama_venue' => 'Grand City Convention Hall',
            'kota' => 'Surabaya',
            'alamat_venue' => 'Jl. Walikota Mustajab No. 1, Surabaya',
            'mulai' => now()->addWeeks(4)->setTime(17, 0),
            'jam_selesai' => 23,
        ], [
            ['Regular', 300000, 800, 0, 'Area festival berdiri.'],
            ['VIP', 650000, 150, 0, 'Kursi depan dan jalur masuk khusus.'],
        ]);

        $this->createEvent($organizer, [
            'judul' => 'Bali Sunset EDM',
            'deskripsi' => 'Pesta musik elektronik sambil menikmati matahari terbenam.',
            'genre' => 'EDM',
            'nama_venue' => 'Garuda Wisnu Kencana',
            'kota' => 'Bali',
            'alamat_venue' => 'Jl. Raya Uluwatu, Ungasan, Badung, Bali',
            'mulai' => now()->addWeeks(6)->setTime(16, 0),
            'jam_selesai' => 23,
        ], [
            // Early Bird sengaja habis terjual untuk mendemokan label "Habis" (FR-31).
            ['Early Bird', 350000, 100, 100, 'Harga spesial untuk pembeli pertama.'],
            ['Regular', 500000, 1500, 0, 'Akses seluruh area festival.'],
        ]);
    }

    /** @param array<int, array{0: string, 1: int, 2: int, 3: int, 4: string}> $kategori */
    private function createEvent(User $organizer, array $data, array $kategori): void
    {
        if (Event::where('judul', $data['judul'])->exists()) {
            return;
        }

        $mulai = $data['mulai'];
        $event = Event::create([
            'id_organizer' => $organizer->id_user,
            'judul' => $data['judul'],
            'deskripsi' => $data['deskripsi'],
            'genre' => $data['genre'],
            'nama_venue' => $data['nama_venue'],
            'kota' => $data['kota'],
            'alamat_venue' => $data['alamat_venue'],
            'tanggal_mulai' => $mulai,
            'tanggal_selesai' => $mulai->copy()->setTime($data['jam_selesai'], 0),
            'status' => Event::PUBLISHED,
        ]);

        foreach ($kategori as [$nama, $harga, $kuota, $terjual, $deskripsi]) {
            TicketCategory::create([
                'id_event' => $event->id_event,
                'nama_kategori' => $nama,
                'harga' => $harga,
                'kuota' => $kuota,
                'terjual' => $terjual,
                'maks_per_pesanan' => 5,
                'mulai_jual' => now()->subWeek()->setTime(10, 0),
                'akhir_jual' => $mulai->copy()->subDay()->setTime(23, 59),
                'deskripsi' => $deskripsi,
            ]);
        }
    }
}
