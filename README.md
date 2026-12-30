# GigsHub API

REST API backend untuk **GigsHub**, aplikasi Android pendamping konser dan pemesanan tiket. Backend ini menyediakan
autentikasi JWT serta data event, lineup artis, kategori tiket, pemesanan tiket, dan ulasan yang dikonsumsi oleh
aplikasi Android (Kotlin + Jetpack Compose).

Proyek Akhir mata kuliah **Pengembangan Aplikasi Mobile 2026**
Mayzi Try Hardi Putra (0254)

Repositori aplikasi Android: [0254_GigsHub](https://github.com/Mayzihardiputra/0254_GigsHub)

---

## Teknologi

| Komponen      | Teknologi                                                      |
|---------------|----------------------------------------------------------------|
| Framework     | Laravel 13 (PHP 8.3)                                           |
| Database      | MySQL 8 (InnoDB, utf8mb4) via Laragon                          |
| Autentikasi   | JWT (`php-open-source-saver/jwt-auth`): Access Token + Refresh Token |
| ORM           | Eloquent                                                       |
| Pengujian     | PHPUnit (feature test)                                         |

## Peran Pengguna

- **USER**: penonton konser. Menjelajahi event, memesan tiket, membayar (simulasi), dan menulis ulasan.
- **ORGANIZER**: penyelenggara. Mengelola event, lineup, dan kategori tiket, serta melakukan check-in E-Ticket.

Peran dipilih saat registrasi dan disertakan sebagai klaim `role` di dalam Access Token.

---

## Cara Menjalankan

### Prasyarat
- Laragon (PHP 8.3+, MySQL 8, Composer) dalam keadaan **Start All**
- Database kosong bernama `gigshub_db` (`utf8mb4_unicode_ci`)

### Langkah instalasi

```bash
git clone https://github.com/Mayzihardiputra/0254_API_GigsHub.git
cd 0254_API_GigsHub

composer install
cp .env.example .env          # Windows: copy .env.example .env

php artisan key:generate
php artisan jwt:secret

php artisan migrate --seed    # membuat 6 tabel + data demo (tanggal event mengikuti waktu saat ini)
php artisan serve             # http://127.0.0.1:8000
```

Konfigurasi database default di `.env` (sesuai Laragon):

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=gigshub_db
DB_USERNAME=root
DB_PASSWORD=
```

### Akses dari aplikasi Android

| Perangkat                  | Base URL                              |
|----------------------------|---------------------------------------|
| Emulator Android Studio    | `http://10.0.2.2:8000/api/`           |
| HP fisik (Wi-Fi yang sama) | `http://<IP-laptop>:8000/api/`, jalankan `php artisan serve --host=0.0.0.0` |

### Akun demo (dari seeder)

| Peran     | Email                    | Kata sandi    |
|-----------|--------------------------|---------------|
| Organizer | `organizer@gigshub.test` | `password123` |
| User      | `budi@gmail.com`         | `password123` |
| User      | `siti@gigshub.test`      | `password123` |

Akun ini hanya untuk pengujian lokal.

Data demo untuk mencoba fitur:

- **Check-in**: E-Ticket `ETK-7F3A9C21` milik Budi pada event Jakarta Rock Night 2026.
- **Ulasan**: Budi memiliki tiket event Yogyakarta Indie Night yang sudah selesai dan belum diulas; Siti sudah mengulasnya.

---

## Format Respons

Seluruh endpoint mengembalikan JSON dengan format seragam:

```json
{ "success": true, "message": "Login berhasil.", "data": { } }
```

```json
{ "success": false, "message": "Data yang dikirim tidak valid.", "errors": { "email": ["..."] } }
```

| Kode | Arti                                                      |
|------|-----------------------------------------------------------|
| 200  | Berhasil                                                  |
| 201  | Data berhasil dibuat                                      |
| 401  | Token tidak ada / tidak valid / kedaluwarsa, atau login gagal |
| 403  | Peran tidak memiliki akses ke endpoint, atau data milik pengguna lain |
| 404  | Data atau endpoint tidak ditemukan                        |
| 409  | Konflik data (misal email sudah terdaftar, kuota tiket tidak cukup, atau E-Ticket sudah dipakai) |
| 422  | Validasi input gagal                                      |

Endpoint terproteksi memerlukan header:

```
Authorization: Bearer <access_token>
Accept: application/json
```

---

## Endpoint

### Autentikasi (tersedia)

| Method | Endpoint             | Akses           | Keterangan |
|--------|----------------------|-----------------|------------|
| POST   | `/api/auth/register` | Publik          | Registrasi akun dengan `nama`, `email`, `no_telepon`, `password` (8-20 huruf atau angka, tanpa simbol), `password_confirmation`, dan `role` (`USER`/`ORGANIZER`). |
| POST   | `/api/auth/login`    | Publik          | Login dengan `email` dan `password`, maksimal 5 percobaan per menit per alamat IP (lebih dari itu `429`). Mengembalikan `access_token` (60 menit), `refresh_token` (7 hari), dan data user. |
| POST   | `/api/auth/refresh`  | Publik          | Kirim `refresh_token` untuk mendapat pasangan token baru. Refresh token lama langsung tidak berlaku (rotasi). |
| POST   | `/api/auth/logout`   | User, Organizer | Mencabut refresh token dan menonaktifkan access token. |
| GET    | `/api/auth/me`       | User, Organizer | Profil pengguna yang sedang login. |

Contoh login:

```bash
curl -X POST http://127.0.0.1:8000/api/auth/login \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"budi@gmail.com","password":"password123"}'
```

### Event (tersedia)

| Method | Endpoint                  | Akses           | Keterangan |
|--------|---------------------------|-----------------|------------|
| GET    | `/api/events`             | User, Organizer | Katalog event `PUBLISHED` yang belum berakhir. Query: `q` (judul, venue, kota, nama artis), `genre`, `kota`, `page` (10 per halaman). |
| GET    | `/api/events/filters`     | User, Organizer | Pilihan filter katalog: daftar `genres` dan `kota` dari event yang dipublikasikan. |
| GET    | `/api/events/{id}`        | User, Organizer | Detail event beserta lineup dan kategori tiket. Pemilik event melihat seluruh data, pengguna lain hanya event `PUBLISHED` dan kategori yang aktif. |
| GET    | `/api/organizer/events`   | Organizer       | Event milik Organizer login. Query: `q`, `status` (`DRAFT`/`PUBLISHED`/`SELESAI`/`DIBATALKAN`), `page`. |
| POST   | `/api/events`             | Organizer       | Tambah event. `judul`, `deskripsi`, `genre`, `nama_venue`, `kota`, dan `alamat_venue` tidak boleh memakai simbol `!@#$%^&*()`. Tanggal mulai setelah waktu sekarang dan maksimal 2 tahun ke depan; tanggal selesai maksimal 14 hari setelah tanggal mulai. |
| PUT    | `/api/events/{id}`        | Organizer       | Ubah event milik sendiri. Aturan jadwal hanya berlaku untuk tanggal yang diubah. |
| DELETE | `/api/events/{id}`        | Organizer       | Hapus event (soft delete). Ditolak `409` bila event memiliki pesanan aktif; ubah status menjadi `DIBATALKAN`. |

### Lineup (tersedia)

| Method | Endpoint                   | Akses           | Keterangan |
|--------|----------------------------|-----------------|------------|
| GET    | `/api/events/{id}/lineups` | User, Organizer | Rundown event, urut waktu tampil. Query: `q` (nama artis atau genre), `panggung`. |
| POST   | `/api/events/{id}/lineups` | Organizer       | Tambah lineup. `nama_artis`, `genre`, `panggung`, dan `deskripsi` tidak boleh memakai simbol `!@#$%^&*()`. Jadwal harus berada dalam waktu event dan tidak bentrok dengan lineup lain pada panggung yang sama. |
| PUT    | `/api/lineups/{id}`        | Organizer       | Ubah lineup. |
| DELETE | `/api/lineups/{id}`        | Organizer       | Hapus lineup. Ditolak `409` bila event sudah `SELESAI`. |

### Kategori Tiket (tersedia)

| Method | Endpoint                             | Akses           | Keterangan |
|--------|--------------------------------------|-----------------|------------|
| GET    | `/api/events/{id}/ticket-categories` | User, Organizer | Kategori tiket urut harga termurah, lengkap dengan `sisa_kuota` dan `status_penjualan` (`BELUM_DIJUAL`/`DIJUAL`/`HABIS`/`DITUTUP`). Query: `q`, `status`. Pengguna selain pemilik event hanya melihat kategori aktif. |
| POST   | `/api/events/{id}/ticket-categories` | Organizer       | Tambah kategori. Nama unik per event tanpa simbol `!@#$%^&*()`, `maks_per_pesanan` 1-10, mulai penjualan tidak boleh sebelum hari ini, dan akhir penjualan tidak boleh melewati waktu mulai event. |
| PUT    | `/api/ticket-categories/{id}`        | Organizer       | Ubah kategori. Aturan mulai penjualan hanya berlaku bila waktunya diubah. Kuota tidak boleh lebih kecil dari tiket terjual, dan harga tidak dapat diubah bila sudah ada pesanan. `is_active = false` menyembunyikan kategori dari penonton. |
| DELETE | `/api/ticket-categories/{id}`        | Organizer       | Hapus kategori. Ditolak `409` bila sudah memiliki pesanan; nonaktifkan penjualannya saja. |

Seluruh endpoint kelola (POST, PUT, DELETE) hanya dapat dipakai oleh Organizer pemilik event; Organizer lain
mendapat `403`.

### Pesanan Tiket (tersedia)

| Method | Endpoint                             | Akses     | Keterangan |
|--------|--------------------------------------|-----------|------------|
| POST   | `/api/orders`                        | User      | Pesan tiket dengan `id_kategori_tiket` dan `jumlah_tiket`. Kuota langsung dipesan dan batas pembayaran 30 menit. Ditolak `409` bila tiket tidak sedang dijual atau kuota tidak cukup. |
| GET    | `/api/orders`                        | User      | Riwayat pesanan sendiri, terbaru lebih dulu. Query: `q` (kode pesanan atau judul event), `status` (`MENUNGGU_PEMBAYARAN`/`LUNAS`/`DIBATALKAN`/`KEDALUWARSA`), `page`. |
| GET    | `/api/orders/{id}`                   | User      | Detail pesanan sendiri, termasuk `kode_eticket` bila `LUNAS`. |
| PATCH  | `/api/orders/{id}/pay`               | User      | Pembayaran simulasi. Status menjadi `LUNAS` dan kode E-Ticket diterbitkan. |
| PATCH  | `/api/orders/{id}/cancel`            | User      | Batalkan pesanan yang belum dibayar; kuota dikembalikan. |
| DELETE | `/api/orders/{id}`                   | User      | Hapus pesanan `DIBATALKAN` atau `KEDALUWARSA` dari riwayat. Pesanan lain ditolak `409`. |
| GET    | `/api/organizer/events/{id}/orders`  | Organizer | Pesanan pada event milik sendiri beserta `ringkasan` penjualan. Query: `q` (kode pesanan atau nama pemesan), `status`, `status_checkin` (`BELUM`/`SUDAH`), `page`. |
| PATCH  | `/api/organizer/orders/check-in`     | Organizer | Check-in dengan `kode_eticket`, opsional `id_event` agar E-Ticket event lain ditolak. `404` bila kode tidak ditemukan, `409` bila sudah dipakai. |
| GET    | `/api/organizer/summary`             | Organizer | Ringkasan Dashboard: `jumlah_event`, `tiket_terjual`, `pendapatan`, dan `tiket_checkin` dari pesanan `LUNAS`. |

Pesanan yang melewati batas pembayaran otomatis menjadi `KEDALUWARSA` dan kuotanya dikembalikan. Pemeriksaan ini
berjalan pada setiap permintaan ke endpoint selain autentikasi, sehingga Laravel Scheduler tidak perlu dijalankan. Perubahan
kuota memakai transaksi dengan penguncian baris agar tiket terjual tidak melebihi kuota.

### Ulasan (tersedia)

| Method | Endpoint                             | Akses     | Keterangan |
|--------|--------------------------------------|-----------|------------|
| GET    | `/api/events/{id}/reviews`           | User      | Ulasan event beserta `rating_rata_rata`, `jumlah_ulasan`, `ulasan_saya`, dan `boleh_mengulas`. Query: `q` (isi komentar), `rating` (1-5), `page`. |
| POST   | `/api/events/{id}/reviews`           | User      | Tulis ulasan dengan `rating` (1-5) dan `komentar` (10-500 karakter). `403` bila tidak memiliki tiket `LUNAS`; `409` bila event belum dimulai, dibatalkan, atau sudah pernah diulas. |
| GET    | `/api/reviews/me`                    | User      | Seluruh ulasan milik sendiri. Query: `q`, `rating`, `page`. |
| PUT    | `/api/reviews/{id}`                  | User      | Ubah ulasan sendiri. |
| DELETE | `/api/reviews/{id}`                  | User      | Hapus ulasan sendiri. |
| GET    | `/api/organizer/events/{id}/reviews` | Organizer | Ulasan pada event milik sendiri. Query: `q`, `rating`, `page`. |

---

## Koleksi Postman

Seluruh endpoint tersedia di [`postman/GigsHub.postman_collection.json`](postman/GigsHub.postman_collection.json): 62 request
dengan contoh respons dan pengujian otomatis, termasuk skenario gagal (`401`, `403`, `404`, `409`, dan `422`).

1. Buka Postman, pilih **Import**, lalu pilih berkas koleksi di atas.
2. Pastikan data demo sudah ada (`php artisan migrate --seed`) dan server berjalan (`php artisan serve`).
3. Klik kanan koleksi **GigsHub API**, pilih **Run collection**, lalu tekan **Run** tanpa mengubah urutan.

Untuk mencoba satu per satu, jalankan **Login Organizer** dan **Login User** lebih dulu; token dan id disimpan otomatis.
Beri jeda 1 menit sebelum menjalankan ulang karena login dibatasi 5 kali per menit. Setiap kali dijalankan penuh, tersisa
1 akun uji, 1 event uji berstatus `DIBATALKAN`, dan 1 pesanan lunas di database.

---

## Struktur Database

Enam tabel utama (detail kolom tersedia pada dokumen SRS, Kamus Data):

| Tabel               | Primary Key         | Relasi |
|---------------------|---------------------|--------|
| `users`             | `id_user`           | 1:N ke `events` (sebagai organizer), `orders`, `reviews` |
| `events`            | `id_event`          | N:1 ke `users`; 1:N ke `lineups`, `ticket_categories`, `reviews` |
| `lineups`           | `id_lineup`         | N:1 ke `events` |
| `ticket_categories` | `id_kategori_tiket` | N:1 ke `events`; 1:N ke `orders` |
| `orders`            | `id_order`          | N:1 ke `users` dan `ticket_categories` |
| `reviews`           | `id_review`         | N:1 ke `users` dan `events`; satu ulasan per user per event |

Aturan bisnis penting ditegakkan dengan CHECK constraint MySQL, misalnya `harga >= 0`, `terjual <= kuota`,
`maks_per_pesanan` 1-10, dan `rating` 1-5.

---

## Struktur Folder Penting

```
app/
├── Http/
│   ├── Controllers/Api/    # Controller REST API
│   ├── Middleware/         # EnsureRole (RBAC: role:ORGANIZER / role:USER), ExpireOverdueOrders
│   ├── Requests/           # Validasi input dan aturan bisnis (FormRequest)
│   └── Resources/          # Format JSON Event, Lineup, Kategori Tiket, Pesanan, dan Ulasan
├── Exceptions/             # OrderConflictException (penolakan 409 pada pesanan)
├── Models/                 # Eloquent: User, Event, Lineup, TicketCategory, Order, Review
├── Services/               # OrderService (pesanan, kuota, check-in), RefreshTokenService (rotasi refresh token)
└── Support/                # ApiResponse (format JSON seragam)
database/
├── migrations/             # Skema 6 tabel sesuai SRS
└── seeders/                # Data demo
routes/api.php              # Daftar endpoint
postman/                    # Koleksi Postman
tests/Feature/              # Feature test API
```

## Menjalankan Test

```bash
php artisan test
```

Test memakai SQLite in-memory, jadi tidak menyentuh database `gigshub_db`.
