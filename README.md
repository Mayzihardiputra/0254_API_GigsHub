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

Akun ini hanya untuk pengujian lokal.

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
| 403  | Peran tidak memiliki akses ke endpoint                    |
| 404  | Data atau endpoint tidak ditemukan                        |
| 409  | Konflik data (misal email sudah terdaftar, atau data yang sudah memiliki pesanan dihapus) |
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
| POST   | `/api/auth/register` | Publik          | Registrasi akun dengan `nama`, `email`, `no_telepon`, `password`, `password_confirmation`, dan `role` (`USER`/`ORGANIZER`). |
| POST   | `/api/auth/login`    | Publik          | Login dengan `email` dan `password`. Mengembalikan `access_token` (60 menit), `refresh_token` (7 hari), dan data user. |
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
| GET    | `/api/events`             | User, Organizer | Katalog event `PUBLISHED`. Query: `q` (judul, venue, kota, nama artis), `genre`, `kota`, `page` (10 per halaman). |
| GET    | `/api/events/filters`     | User, Organizer | Pilihan filter katalog: daftar `genres` dan `kota` dari event yang dipublikasikan. |
| GET    | `/api/events/{id}`        | User, Organizer | Detail event beserta lineup dan kategori tiket. Pemilik event melihat seluruh data, pengguna lain hanya event `PUBLISHED` dan kategori yang aktif. |
| GET    | `/api/organizer/events`   | Organizer       | Event milik Organizer login. Query: `q`, `status` (`DRAFT`/`PUBLISHED`/`SELESAI`/`DIBATALKAN`), `page`. |
| POST   | `/api/events`             | Organizer       | Tambah event. |
| PUT    | `/api/events/{id}`        | Organizer       | Ubah event milik sendiri. |
| DELETE | `/api/events/{id}`        | Organizer       | Hapus event (soft delete). Ditolak `409` bila event memiliki pesanan aktif; ubah status menjadi `DIBATALKAN`. |

### Lineup (tersedia)

| Method | Endpoint                   | Akses           | Keterangan |
|--------|----------------------------|-----------------|------------|
| GET    | `/api/events/{id}/lineups` | User, Organizer | Rundown event, urut waktu tampil. Query: `q` (nama artis atau genre), `panggung`. |
| POST   | `/api/events/{id}/lineups` | Organizer       | Tambah lineup. Jadwal harus berada dalam waktu event dan tidak bentrok dengan lineup lain pada panggung yang sama. |
| PUT    | `/api/lineups/{id}`        | Organizer       | Ubah lineup. |
| DELETE | `/api/lineups/{id}`        | Organizer       | Hapus lineup. Ditolak `409` bila event sudah `SELESAI`. |

### Kategori Tiket (tersedia)

| Method | Endpoint                             | Akses           | Keterangan |
|--------|--------------------------------------|-----------------|------------|
| GET    | `/api/events/{id}/ticket-categories` | User, Organizer | Kategori tiket urut harga termurah, lengkap dengan `sisa_kuota` dan `status_penjualan` (`BELUM_DIJUAL`/`DIJUAL`/`HABIS`/`DITUTUP`). Query: `q`, `status`. Pengguna selain pemilik event hanya melihat kategori aktif. |
| POST   | `/api/events/{id}/ticket-categories` | Organizer       | Tambah kategori. Nama unik per event, `maks_per_pesanan` 1-10, dan akhir penjualan tidak boleh melewati waktu mulai event. |
| PUT    | `/api/ticket-categories/{id}`        | Organizer       | Ubah kategori. Kuota tidak boleh lebih kecil dari tiket terjual, dan harga tidak dapat diubah bila sudah ada pesanan. `is_active = false` menyembunyikan kategori dari penonton. |
| DELETE | `/api/ticket-categories/{id}`        | Organizer       | Hapus kategori. Ditolak `409` bila sudah memiliki pesanan; nonaktifkan penjualannya saja. |

Seluruh endpoint kelola (POST, PUT, DELETE) hanya dapat dipakai oleh Organizer pemilik event; Organizer lain
mendapat `403`.

### Fitur dalam pengembangan

| Modul          | Endpoint utama                                                        |
|----------------|-----------------------------------------------------------------------|
| Pesanan Tiket  | `/api/orders`, `/api/orders/{id}/pay`, `/api/orders/{id}/cancel`, `/api/organizer/orders/check-in` |
| Ulasan         | `/api/reviews`, `/api/reviews/me`, `/api/organizer/events/{id}/reviews` |

----------------|-----------------------------------------------------------------------|
| Event          | `/api/events`, `/api/organizer/events`                                |
| Lineup         | `/api/events/{id}/lineups`, `/api/organizer/lineups`                  |
| Kategori Tiket | `/api/events/{id}/ticket-categories`, `/api/organizer/ticket-categories` |
| Pesanan Tiket  | `/api/orders`, `/api/orders/{id}/pay`, `/api/orders/{id}/cancel`, `/api/organizer/orders/check-in` |
| Ulasan         | `/api/reviews`, `/api/reviews/me`, `/api/organizer/events/{id}/reviews` |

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
│   ├── Middleware/         # EnsureRole (RBAC: role:ORGANIZER / role:USER)
│   ├── Requests/           # Validasi input dan aturan bisnis (FormRequest)
│   └── Resources/          # Format JSON Event, Lineup, dan Kategori Tiket
├── Models/                 # Eloquent: User, Event, Lineup, TicketCategory, Order, Review
├── Services/               # RefreshTokenService (penerbitan, validasi, rotasi refresh token)
└── Support/                # ApiResponse (format JSON seragam)
database/
├── migrations/             # Skema 6 tabel sesuai SRS
└── seeders/                # Data demo
routes/api.php              # Daftar endpoint
tests/Feature/              # Feature test API
```

## Menjalankan Test

```bash
php artisan test
```

Test memakai SQLite in-memory, jadi tidak menyentuh database `gigshub_db`.
