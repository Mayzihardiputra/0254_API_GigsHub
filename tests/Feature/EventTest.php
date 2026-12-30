<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Lineup;
use App\Models\Order;
use App\Models\Review;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventTest extends TestCase
{
    use RefreshDatabase;

    private User $organizer;
    private User $otherOrganizer;
    private User $penonton;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizer = $this->makeUser('org@gigshub.test', User::ROLE_ORGANIZER);
        $this->otherOrganizer = $this->makeUser('org2@gigshub.test', User::ROLE_ORGANIZER);
        $this->penonton = $this->makeUser('budi@gmail.com', User::ROLE_USER);
    }

    private function makeUser(string $email, string $role): User
    {
        return User::create([
            'nama' => 'Pengguna Tes',
            'email' => $email,
            'password_hash' => 'password123',
            'role' => $role,
        ]);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'judul' => 'Jakarta Rock Night',
            'deskripsi' => 'Konser rock tahunan.',
            'genre' => 'Rock',
            'nama_venue' => 'Istora Senayan',
            'kota' => 'Jakarta',
            'alamat_venue' => 'Jl. Pintu Satu Senayan',
            'tanggal_mulai' => now()->addDays(10)->format('Y-m-d 18:00:00'),
            'tanggal_selesai' => now()->addDays(10)->format('Y-m-d 23:00:00'),
            'poster_url' => 'https://img.gigshub.id/poster/1.jpg',
        ], $override);
    }

    private function makeEvent(User $owner, array $override = []): Event
    {
        return Event::create(array_merge($this->payload(), [
            'id_organizer' => $owner->id_user,
            'status' => Event::PUBLISHED,
        ], $override));
    }

    private function makeCategory(Event $event, string $nama, int $harga, array $override = []): TicketCategory
    {
        return TicketCategory::create(array_merge([
            'id_event' => $event->id_event,
            'nama_kategori' => $nama,
            'harga' => $harga,
            'kuota' => 100,
            'mulai_jual' => now()->subDay(),
            'akhir_jual' => now()->addDays(9),
        ], $override));
    }

    // ---------- Create ----------

    public function test_organizer_can_create_event_with_default_draft_status(): void
    {
        $this->actingAs($this->organizer, 'api')
            ->postJson('/api/events', $this->payload())
            ->assertCreated()
            ->assertJsonPath('message', 'Event berhasil ditambahkan.')
            ->assertJsonPath('data.status', Event::DRAFT)
            ->assertJsonPath('data.id_organizer', $this->organizer->id_user)
            ->assertJsonPath('data.lineups', [])
            ->assertJsonPath('data.ticket_categories', []);

        $this->assertDatabaseHas('events', ['judul' => 'Jakarta Rock Night', 'is_active' => true]);
    }

    public function test_create_event_validates_required_fields_dates_and_status(): void
    {
        $this->actingAs($this->organizer, 'api')
            ->postJson('/api/events', $this->payload([
                'judul' => '',
                'tanggal_selesai' => now()->addDays(9)->format('Y-m-d H:i:s'),
                'poster_url' => 'bukan-url',
                'status' => Event::SELESAI,
            ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.judul.0', 'Judul wajib diisi.')
            ->assertJsonPath('errors.tanggal_selesai.0', 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.')
            ->assertJsonValidationErrors(['poster_url', 'status']);

        $this->actingAs($this->organizer, 'api')
            ->postJson('/api/events', $this->payload(['tanggal_mulai' => now()->subDay()->format('Y-m-d H:i:s')]))
            ->assertStatus(422)
            ->assertJsonPath('errors.tanggal_mulai.0', 'Tanggal mulai harus setelah waktu sekarang.');
    }

    public function test_event_information_and_location_reject_symbols_but_accept_numbers(): void
    {
        foreach (str_split('!@#$%^&*()') as $symbol) {
            $this->actingAs($this->organizer, 'api')
                ->postJson('/api/events', $this->payload([
                    'judul' => "Rock{$symbol}Night",
                    'deskripsi' => "Konser{$symbol}",
                    'genre' => "{$symbol}Rock",
                    'nama_venue' => "Istora{$symbol}",
                    'kota' => "Jakarta{$symbol}",
                    'alamat_venue' => "Jl. Satu {$symbol}",
                ]))
                ->assertStatus(422)
                ->assertJsonPath('errors.judul.0', 'Judul tidak boleh memakai simbol !@#$%^&*().')
                ->assertJsonPath('errors.nama_venue.0', 'Nama venue tidak boleh memakai simbol !@#$%^&*().')
                ->assertJsonValidationErrors(['deskripsi', 'genre', 'kota', 'alamat_venue']);
        }

        $this->actingAs($this->organizer, 'api')
            ->postJson('/api/events', $this->payload([
                'judul' => 'Rock Night 2027: Hari ke-2',
                'deskripsi' => "Mulai pukul 18.00, gate 3.\nBawa e-ticket, ya?",
                'genre' => 'Pop 90-an',
                'nama_venue' => 'Hall 3',
                'alamat_venue' => 'Jl. Tamansari No. 73, RT 01/RW 02',
            ]))
            ->assertCreated();
    }

    public function test_event_schedule_cannot_be_too_far_or_too_long(): void
    {
        $post = fn ($mulai, $selesai) => $this->actingAs($this->organizer, 'api')->postJson('/api/events', $this->payload([
            'tanggal_mulai' => $mulai->format('Y-m-d H:i:s'),
            'tanggal_selesai' => $selesai->format('Y-m-d H:i:s'),
        ]));
        $limit = now()->addYearsNoOverflow(2)->setTime(18, 0);

        $post($limit, $limit->copy()->addDays(14)->setTime(23, 59))->assertCreated();

        $post($limit->copy()->addDay(), $limit->copy()->addDay()->addHours(3))
            ->assertStatus(422)
            ->assertJsonPath('errors.tanggal_mulai.0', 'Tanggal mulai maksimal 2 tahun dari hari ini.');
        $post(now()->setYear(2599), now()->setYear(2599))->assertStatus(422)->assertJsonValidationErrors('tanggal_mulai');
        $post(now()->setYear(1990), now()->addDay())
            ->assertStatus(422)
            ->assertJsonPath('errors.tanggal_mulai.0', 'Tanggal mulai harus setelah waktu sekarang.');

        $mulai = now()->addDays(10);
        $post($mulai, $mulai->copy()->addDays(15)->startOfDay())
            ->assertStatus(422)
            ->assertJsonPath('errors.tanggal_selesai.0', 'Tanggal selesai maksimal 14 hari setelah tanggal mulai.');
    }

    public function test_update_keeps_old_schedule_but_rejects_new_invalid_dates(): void
    {
        $old = [
            'tanggal_mulai' => now()->subDays(40)->format('Y-m-d 18:00:00'),
            'tanggal_selesai' => now()->subDays(10)->format('Y-m-d 23:00:00'),
        ];
        $event = $this->makeEvent($this->organizer, $old);
        $put = fn (array $override) => $this->actingAs($this->organizer, 'api')
            ->putJson("/api/events/{$event->id_event}", $this->payload(array_merge($old, $override)));

        $put(['judul' => 'Judul Baru'])->assertOk()->assertJsonPath('data.judul', 'Judul Baru');

        $put(['tanggal_mulai' => now()->subDays(41)->format('Y-m-d 18:00:00')])
            ->assertStatus(422)
            ->assertJsonPath('errors.tanggal_mulai.0', 'Tanggal mulai harus setelah waktu sekarang.');
        $put(['tanggal_selesai' => '2599-01-01 23:00:00'])
            ->assertStatus(422)
            ->assertJsonPath('errors.tanggal_selesai.0', 'Tanggal selesai maksimal 14 hari setelah tanggal mulai.');
    }

    public function test_only_organizer_can_create_event(): void
    {
        $this->postJson('/api/events', $this->payload())->assertUnauthorized();

        $this->actingAs($this->penonton, 'api')
            ->postJson('/api/events', $this->payload())
            ->assertForbidden();
    }

    // ---------- Read & Search ----------

    public function test_catalog_lists_only_published_active_events_with_pagination(): void
    {
        $published = $this->makeEvent($this->organizer);
        $this->makeEvent($this->organizer, ['judul' => 'Draft Event', 'status' => Event::DRAFT]);
        $this->makeEvent($this->organizer, ['judul' => 'Deleted Event', 'is_active' => false]);
        $this->makeCategory($published, 'VIP', 750000);
        $this->makeCategory($published, 'Presale', 250000);
        $this->makeCategory($published, 'Ditutup', 100000, ['is_active' => false]);

        $this->actingAs($this->penonton, 'api')
            ->getJson('/api/events')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id_event', $published->id_event)
            ->assertJsonPath('data.items.0.harga_mulai', 250000)
            ->assertJsonPath('data.current_page', 1)
            ->assertJsonPath('data.per_page', 10)
            ->assertJsonPath('data.total', 1);
    }

    public function test_catalog_search_by_title_city_or_artist_and_filter_genre(): void
    {
        $rock = $this->makeEvent($this->organizer);
        Lineup::create([
            'id_event' => $rock->id_event, 'nama_artis' => 'Seringai', 'genre' => 'Metal', 'panggung' => 'Main',
            'waktu_mulai' => $rock->tanggal_mulai, 'waktu_selesai' => $rock->tanggal_selesai, 'urutan_tampil' => 1,
        ]);
        $this->makeEvent($this->organizer, ['judul' => 'Bandung Jazz', 'genre' => 'Jazz', 'kota' => 'Bandung']);

        $this->actingAs($this->penonton, 'api');

        $this->getJson('/api/events?q=seringai')->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.judul', 'Jakarta Rock Night');
        $this->getJson('/api/events?q=Bandung')->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.judul', 'Bandung Jazz');
        $this->getJson('/api/events?genre=Jazz')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/events?q=tidak-ada')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_catalog_filters_list_genres_and_cities_of_published_events_only(): void
    {
        $this->makeEvent($this->organizer, ['genre' => 'Rock', 'kota' => 'Jakarta']);
        $this->makeEvent($this->organizer, ['judul' => 'Rock Lagi', 'genre' => 'Rock', 'kota' => 'Jakarta']);
        $this->makeEvent($this->otherOrganizer, ['genre' => 'Jazz', 'kota' => 'Bandung']);
        $this->makeEvent($this->organizer, ['genre' => 'Pop', 'kota' => 'Bali', 'status' => Event::DRAFT]);
        $this->makeEvent($this->organizer, ['genre' => 'EDM', 'kota' => 'Medan', 'is_active' => false]);

        $this->actingAs($this->penonton, 'api')
            ->getJson('/api/events/filters')
            ->assertOk()
            ->assertJsonPath('data.genres', ['Jazz', 'Rock'])
            ->assertJsonPath('data.kota', ['Bandung', 'Jakarta']);
    }

    public function test_ended_event_leaves_catalog_but_ongoing_event_stays(): void
    {
        $this->makeEvent($this->organizer, [
            'judul' => 'Sudah Berakhir', 'genre' => 'Jazz',
            'tanggal_mulai' => now()->subDay(), 'tanggal_selesai' => now()->subHour(),
        ]);
        $this->makeEvent($this->organizer, [
            'judul' => 'Sedang Berlangsung', 'genre' => 'Pop',
            'tanggal_mulai' => now()->subHour(), 'tanggal_selesai' => now()->addHours(3),
        ]);

        $catalog = $this->actingAs($this->penonton, 'api')->getJson('/api/events')->assertOk();
        $this->assertStringContainsString('Sedang Berlangsung', $catalog->getContent());
        $this->assertStringNotContainsString('Sudah Berakhir', $catalog->getContent());

        $this->getJson('/api/events/filters')->assertOk()->assertJsonPath('data.genres', ['Pop']);
    }

    public function test_organizer_list_shows_own_events_in_all_statuses(): void
    {
        $this->makeEvent($this->organizer);
        $this->makeEvent($this->organizer, ['judul' => 'Draft Event', 'status' => Event::DRAFT]);
        $this->makeEvent($this->organizer, ['judul' => 'Deleted Event', 'is_active' => false]);
        $this->makeEvent($this->otherOrganizer, ['judul' => 'Milik Orang Lain']);

        $this->actingAs($this->organizer, 'api');

        $this->getJson('/api/organizer/events')->assertOk()->assertJsonCount(2, 'data.items');
        $this->getJson('/api/organizer/events?status=DRAFT')->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.judul', 'Draft Event');

        $this->actingAs($this->penonton, 'api')->getJson('/api/organizer/events')->assertForbidden();
    }

    public function test_event_detail_contains_lineups_ticket_categories_and_rating(): void
    {
        $event = $this->makeEvent($this->organizer);
        $this->makeCategory($event, 'VIP', 750000, ['terjual' => 30]);
        $this->makeCategory($event, 'Nonaktif', 50000, ['is_active' => false]);
        Review::create(['id_user' => $this->penonton->id_user, 'id_event' => $event->id_event, 'rating' => 4,
            'komentar' => 'Seru!']);

        $this->actingAs($this->penonton, 'api')
            ->getJson("/api/events/{$event->id_event}")
            ->assertOk()
            ->assertJsonPath('data.organizer.id_user', $this->organizer->id_user)
            ->assertJsonCount(1, 'data.ticket_categories')
            ->assertJsonPath('data.ticket_categories.0.sisa_kuota', 70)
            ->assertJsonPath('data.ticket_categories.0.status_penjualan', 'DIJUAL')
            ->assertJsonPath('data.rating_rata_rata', 4)
            ->assertJsonPath('data.jumlah_ulasan', 1);

        // Pemilik event juga melihat kategori yang dinonaktifkan.
        $this->actingAs($this->organizer, 'api')
            ->getJson("/api/events/{$event->id_event}")
            ->assertJsonCount(2, 'data.ticket_categories');
    }

    public function test_draft_event_is_visible_only_to_its_owner(): void
    {
        $draft = $this->makeEvent($this->organizer, ['status' => Event::DRAFT]);

        $this->actingAs($this->penonton, 'api')->getJson("/api/events/{$draft->id_event}")->assertNotFound();
        $this->actingAs($this->otherOrganizer, 'api')->getJson("/api/events/{$draft->id_event}")->assertNotFound();
        $this->actingAs($this->organizer, 'api')->getJson("/api/events/{$draft->id_event}")->assertOk();
        $this->actingAs($this->penonton, 'api')->getJson('/api/events/99999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Data tidak ditemukan.');
    }

    // ---------- Update ----------

    public function test_owner_can_update_event_and_publish_it(): void
    {
        $event = $this->makeEvent($this->organizer, ['status' => Event::DRAFT]);

        $this->actingAs($this->organizer, 'api')
            ->putJson("/api/events/{$event->id_event}", $this->payload([
                'judul' => 'Jakarta Rock Night 2027',
                'status' => Event::PUBLISHED,
            ]))
            ->assertOk()
            ->assertJsonPath('message', 'Event berhasil diperbarui.')
            ->assertJsonPath('data.judul', 'Jakarta Rock Night 2027')
            ->assertJsonPath('data.status', Event::PUBLISHED);
    }

    public function test_update_rejects_other_organizer_and_invalid_status_transition(): void
    {
        $event = $this->makeEvent($this->organizer, ['status' => Event::DRAFT]);

        $this->actingAs($this->otherOrganizer, 'api')
            ->putJson("/api/events/{$event->id_event}", $this->payload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Anda tidak memiliki akses ke event ini.');

        $this->actingAs($this->organizer, 'api')
            ->putJson("/api/events/{$event->id_event}", $this->payload(['status' => Event::SELESAI]))
            ->assertStatus(422)
            ->assertJsonPath('errors.status.0', 'Status event tidak dapat diubah dari DRAFT menjadi SELESAI.');

        $event->update(['status' => Event::PUBLISHED]);
        $this->actingAs($this->organizer, 'api')
            ->putJson("/api/events/{$event->id_event}", $this->payload(['status' => Event::DIBATALKAN]))
            ->assertOk()
            ->assertJsonPath('data.status', Event::DIBATALKAN);
    }

    // ---------- Delete ----------

    public function test_owner_can_soft_delete_event_without_active_orders(): void
    {
        $event = $this->makeEvent($this->organizer);

        $this->actingAs($this->otherOrganizer, 'api')
            ->deleteJson("/api/events/{$event->id_event}")
            ->assertForbidden();

        $this->actingAs($this->organizer, 'api')
            ->deleteJson("/api/events/{$event->id_event}")
            ->assertOk()
            ->assertJsonPath('message', 'Event berhasil dihapus.');

        $this->assertDatabaseHas('events', ['id_event' => $event->id_event, 'is_active' => false]);
        $this->actingAs($this->organizer, 'api')->getJson("/api/events/{$event->id_event}")->assertNotFound();
    }

    public function test_delete_is_rejected_when_event_has_active_orders(): void
    {
        $event = $this->makeEvent($this->organizer);
        $vip = $this->makeCategory($event, 'VIP', 750000, ['terjual' => 1]);
        Order::create([
            'kode_order' => 'GH-TEST-0001',
            'id_user' => $this->penonton->id_user,
            'id_kategori_tiket' => $vip->id_kategori_tiket,
            'jumlah_tiket' => 1,
            'harga_satuan' => 750000,
            'total_harga' => 750000,
            'status_order' => Order::LUNAS,
            'batas_pembayaran' => now()->addMinutes(30),
        ]);

        $this->actingAs($this->organizer, 'api')
            ->deleteJson("/api/events/{$event->id_event}")
            ->assertStatus(409);

        $this->assertDatabaseHas('events', ['id_event' => $event->id_event, 'is_active' => true]);
    }
}
