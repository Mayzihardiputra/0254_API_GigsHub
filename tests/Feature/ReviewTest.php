<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoEventSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $organizer;
    private User $budi;
    private User $sari;
    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizer = $this->makeUser('Organizer Satu', User::ROLE_ORGANIZER);
        $this->budi = $this->makeUser('Budi Santoso', User::ROLE_USER);
        $this->sari = $this->makeUser('Sari Dewi', User::ROLE_USER);
        // Event sudah dimulai satu jam lalu dan Budi memiliki tiketnya.
        $this->event = $this->makeEvent();
        $this->makeOrder($this->budi, $this->event);
    }

    private function makeUser(string $nama, string $role): User
    {
        return User::create([
            'nama' => $nama,
            'email' => str_replace(' ', '.', strtolower($nama)).'@gigshub.test',
            'password_hash' => 'password123',
            'role' => $role,
        ]);
    }

    private function makeEvent(array $override = []): Event
    {
        return Event::create(array_merge([
            'id_organizer' => $this->organizer->id_user,
            'judul' => 'Jakarta Rock Night',
            'deskripsi' => 'Konser tahunan.',
            'genre' => 'Rock',
            'nama_venue' => 'Istora Senayan',
            'kota' => 'Jakarta',
            'alamat_venue' => 'Jl. Pintu Satu Senayan',
            'tanggal_mulai' => now()->subHour(),
            'tanggal_selesai' => now()->addHours(4),
            'status' => Event::PUBLISHED,
        ], $override));
    }

    private function makeOrder(User $user, Event $event, string $status = Order::LUNAS): Order
    {
        $category = $event->ticketCategories()->firstOrCreate(['nama_kategori' => 'VIP'], [
            'harga' => 100000,
            'kuota' => 100,
            'terjual' => 0,
            'maks_per_pesanan' => 5,
            'mulai_jual' => now()->subWeek(),
            'akhir_jual' => now()->subHours(2),
        ]);

        return Order::create([
            'kode_order' => 'GH-TEST-'.uniqid(),
            'id_user' => $user->id_user,
            'id_kategori_tiket' => $category->id_kategori_tiket,
            'jumlah_tiket' => 1,
            'harga_satuan' => 100000,
            'total_harga' => 100000,
            'status_order' => $status,
            'batas_pembayaran' => now()->addMinutes(30),
        ]);
    }

    private function makeReview(User $user, int $rating, string $komentar, ?Event $event = null): Review
    {
        return Review::create([
            'id_user' => $user->id_user,
            'id_event' => ($event ?? $this->event)->id_event,
            'rating' => $rating,
            'komentar' => $komentar,
        ]);
    }

    private function url(?Event $event = null): string
    {
        return '/api/events/'.($event ?? $this->event)->id_event.'/reviews';
    }

    private function send(array $override = [], ?User $as = null, ?Event $event = null): TestResponse
    {
        return $this->actingAs($as ?? $this->budi, 'api')->postJson($this->url($event), array_merge([
            'rating' => 5,
            'komentar' => 'Konsernya seru sekali!',
        ], $override));
    }

    // ---------- Create ----------

    public function test_ticket_owner_can_review_started_event(): void
    {
        $this->send()
            ->assertCreated()
            ->assertJsonPath('message', 'Ulasan berhasil dikirim.')
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.nama_pengulas', 'Budi Santoso');

        $this->assertDatabaseHas('reviews', ['id_user' => $this->budi->id_user, 'komentar' => 'Konsernya seru sekali!']);
    }

    public function test_review_input_is_validated(): void
    {
        $this->send(['rating' => null, 'komentar' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.rating.0', 'Rating wajib dipilih.')
            ->assertJsonPath('errors.komentar.0', 'Komentar wajib diisi.');
        $this->send(['rating' => 6, 'komentar' => 'Pendek'])->assertUnprocessable()
            ->assertJsonPath('errors.rating.0', 'Rating harus antara 1 dan 5.')
            ->assertJsonPath('errors.komentar.0', 'Komentar minimal 10 karakter.');
        $this->send(['rating' => 0])->assertUnprocessable();
        $this->send(['rating' => 4.5])->assertUnprocessable();
        // Spasi di ujung tidak ikut dihitung.
        $this->send(['komentar' => 'Bagus           '])->assertUnprocessable();
        $this->send(['komentar' => str_repeat('a', 501)])->assertUnprocessable();

        $this->send(['komentar' => str_repeat('a', 500)])->assertCreated();
    }

    public function test_only_paid_ticket_owners_can_review(): void
    {
        $this->send(as: $this->sari)->assertForbidden()
            ->assertJsonPath('message', 'Ulasan hanya dapat ditulis oleh pemilik tiket event ini.');

        foreach ([Order::MENUNGGU_PEMBAYARAN, Order::DIBATALKAN, Order::KEDALUWARSA] as $status) {
            $this->makeOrder($this->sari, $this->event, $status);
        }
        $this->send(as: $this->sari)->assertForbidden();

        $this->makeOrder($this->sari, $this->event);
        $this->send(as: $this->sari)->assertCreated();
    }

    public function test_event_must_have_started_and_not_be_cancelled(): void
    {
        $upcoming = $this->makeEvent(['tanggal_mulai' => now()->addMinute()]);
        $this->makeOrder($this->budi, $upcoming);
        $this->send(event: $upcoming)->assertConflict()
            ->assertJsonPath('message', 'Ulasan dapat ditulis setelah event dimulai.');

        $this->travel(1)->minutes();
        $this->send(event: $upcoming)->assertCreated();

        $this->event->update(['status' => Event::DIBATALKAN]);
        $this->send()->assertConflict();
    }

    public function test_second_review_for_same_event_is_rejected(): void
    {
        $this->send()->assertCreated();
        $this->send(['komentar' => 'Ulasan kedua saya.'])->assertConflict()
            ->assertJsonPath('message', 'Anda sudah memberi ulasan untuk event ini.');

        $this->assertDatabaseCount('reviews', 1);
    }

    // ---------- Read & Search ----------

    public function test_event_reviews_include_rating_summary_and_can_be_filtered(): void
    {
        $this->makeReview($this->budi, 5, 'Sound system mantap!');
        $this->makeReview($this->sari, 4, 'Antrean masuk agak panjang.');
        $this->actingAs($this->sari, 'api');

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('data.items.0.nama_pengulas', 'Sari Dewi')
            ->assertJsonPath('data.items.1.nama_pengulas', 'Budi Santoso')
            ->assertJsonPath('data.rating_rata_rata', 4.5)
            ->assertJsonPath('data.jumlah_ulasan', 2);

        // Ringkasan tetap menghitung semua ulasan walau daftar difilter.
        $this->getJson($this->url().'?rating=5')
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.rating', 5)
            ->assertJsonPath('data.jumlah_ulasan', 2);
        $this->getJson($this->url().'?q=antrean')->assertJsonPath('data.total', 1);
        $this->getJson($this->url().'?q=antrean&rating=5')->assertJsonPath('data.total', 0);
        $this->getJson($this->url().'?rating=9')->assertUnprocessable();
    }

    public function test_event_reviews_tell_whether_user_may_write_one(): void
    {
        $this->actingAs($this->budi, 'api')->getJson($this->url())
            ->assertJsonPath('data.boleh_mengulas', true)
            ->assertJsonPath('data.ulasan_saya', null)
            ->assertJsonPath('data.rating_rata_rata', null);

        $review = $this->makeReview($this->budi, 5, 'Sound system mantap!');

        $this->getJson($this->url())
            ->assertJsonPath('data.boleh_mengulas', false)
            ->assertJsonPath('data.ulasan_saya.id_review', $review->id_review);
        $this->actingAs($this->sari, 'api')->getJson($this->url())
            ->assertJsonPath('data.boleh_mengulas', false)
            ->assertJsonPath('data.ulasan_saya', null);
    }

    public function test_my_reviews_only_lists_own_reviews_with_event(): void
    {
        $this->makeReview($this->budi, 5, 'Sound system mantap!');
        $this->makeReview($this->sari, 4, 'Antrean masuk agak panjang.');

        $this->actingAs($this->budi, 'api')->getJson('/api/reviews/me')->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.komentar', 'Sound system mantap!')
            ->assertJsonPath('data.items.0.event.judul', 'Jakarta Rock Night');
    }

    public function test_organizer_reads_reviews_of_own_events_only(): void
    {
        $this->makeReview($this->budi, 5, 'Sound system mantap!');
        $url = "/api/organizer/events/{$this->event->id_event}/reviews";

        $this->actingAs($this->organizer, 'api')->getJson("$url?q=mantap")->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.rating_rata_rata', 5)
            ->assertJsonMissingPath('data.boleh_mengulas');

        $other = $this->makeUser('Organizer Dua', User::ROLE_ORGANIZER);
        $this->actingAs($other, 'api')->getJson($url)->assertForbidden();
        $this->actingAs($this->budi, 'api')->getJson($url)->assertForbidden();
        $this->send(as: $this->organizer)->assertForbidden();
    }

    // ---------- Update & Delete ----------

    public function test_author_can_update_review_with_same_validation(): void
    {
        $review = $this->makeReview($this->budi, 5, 'Sound system mantap!');
        $url = "/api/reviews/{$review->id_review}";
        $this->actingAs($this->budi, 'api');

        $this->putJson($url, ['rating' => 3, 'komentar' => 'Lumayan, tapi panas.'])->assertOk()
            ->assertJsonPath('message', 'Ulasan berhasil diperbarui.')
            ->assertJsonPath('data.rating', 3);
        $this->putJson($url, ['rating' => 3, 'komentar' => 'Pendek'])->assertUnprocessable();

        $this->assertSame('Lumayan, tapi panas.', $review->refresh()->komentar);
    }

    public function test_author_can_delete_review_and_write_a_new_one(): void
    {
        $review = $this->makeReview($this->budi, 5, 'Sound system mantap!');

        $this->actingAs($this->budi, 'api')->deleteJson("/api/reviews/{$review->id_review}")->assertOk()
            ->assertJsonPath('message', 'Ulasan berhasil dihapus.');
        $this->assertDatabaseCount('reviews', 0);
        $this->send()->assertCreated();
    }

    public function test_users_cannot_change_reviews_of_others(): void
    {
        $review = $this->makeReview($this->budi, 5, 'Sound system mantap!');
        $url = "/api/reviews/{$review->id_review}";
        $this->actingAs($this->sari, 'api');

        $this->putJson($url, ['rating' => 1, 'komentar' => 'Diubah orang lain.'])->assertForbidden();
        $this->deleteJson($url)->assertForbidden()->assertJsonPath('message', 'Ulasan bukan milik Anda.');
        $this->assertSame(5, $review->refresh()->rating);
    }

    // ---------- Data demo ----------

    public function test_demo_seeder_gives_budi_an_event_to_review_and_can_run_twice(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoEventSeeder::class);

        $event = Event::where('judul', 'Yogyakarta Indie Night')->sole();
        $budi = User::where('email', 'budi@gmail.com')->sole();

        $this->send(as: $budi, event: $event)->assertCreated();

        // Data demo harus mengikuti aturan aplikasi: tidak ada ulasan untuk event yang belum dimulai.
        $this->assertSame(0, Review::whereHas('event', fn ($q) => $q->where('tanggal_mulai', '>', now()))->count());
        $this->assertSame(2, $event->reviews()->count());
        $this->assertSame(
            (int) $event->ticketCategories()->sum('terjual'),
            (int) $event->orders()->sum('jumlah_tiket')
        );
    }
}
