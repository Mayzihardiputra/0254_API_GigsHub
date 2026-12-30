<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketCategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $organizer;
    private User $otherOrganizer;
    private User $penonton;
    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizer = $this->makeUser('org@gigshub.test', User::ROLE_ORGANIZER);
        $this->otherOrganizer = $this->makeUser('org2@gigshub.test', User::ROLE_ORGANIZER);
        $this->penonton = $this->makeUser('budi@gmail.com', User::ROLE_USER);
        $this->event = $this->makeEvent();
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

    /** Event dimulai 30 hari lagi pukul 18:00. */
    private function makeEvent(array $override = []): Event
    {
        return Event::create(array_merge([
            'id_organizer' => $this->organizer->id_user,
            'judul' => 'Jakarta Rock Night',
            'deskripsi' => 'Konser rock tahunan.',
            'genre' => 'Rock',
            'nama_venue' => 'Istora Senayan',
            'kota' => 'Jakarta',
            'alamat_venue' => 'Jl. Pintu Satu Senayan',
            'tanggal_mulai' => now()->addDays(30)->setTime(18, 0),
            'tanggal_selesai' => now()->addDays(30)->setTime(23, 0),
            'status' => Event::PUBLISHED,
        ], $override));
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'nama_kategori' => 'VIP',
            'harga' => 750000,
            'kuota' => 200,
            'maks_per_pesanan' => 4,
            'mulai_jual' => today()->format('Y-m-d H:i:s'),
            'akhir_jual' => now()->addDays(29)->format('Y-m-d H:i:s'),
            'deskripsi' => 'Area depan panggung.',
        ], $override);
    }

    private function makeCategory(array $override = []): TicketCategory
    {
        return $this->event->ticketCategories()->create($this->payload($override));
    }

    private function makeOrder(TicketCategory $category, string $status = Order::LUNAS): Order
    {
        return Order::create([
            'kode_order' => 'GH-TEST-'.uniqid(),
            'id_user' => $this->penonton->id_user,
            'id_kategori_tiket' => $category->id_kategori_tiket,
            'jumlah_tiket' => 1,
            'harga_satuan' => $category->harga,
            'total_harga' => $category->harga,
            'status_order' => $status,
            'batas_pembayaran' => now()->addMinutes(30),
        ]);
    }

    private function url(): string
    {
        return "/api/events/{$this->event->id_event}/ticket-categories";
    }

    // ---------- Create ----------

    public function test_owner_can_create_ticket_category(): void
    {
        $this->actingAs($this->organizer, 'api')
            ->postJson($this->url(), $this->payload())
            ->assertCreated()
            ->assertJsonPath('message', 'Kategori tiket berhasil ditambahkan.')
            ->assertJsonPath('data.nama_kategori', 'VIP')
            ->assertJsonPath('data.harga', 750000)
            ->assertJsonPath('data.terjual', 0)
            ->assertJsonPath('data.sisa_kuota', 200)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.status_penjualan', TicketCategory::DIJUAL);
    }

    public function test_category_name_and_description_reject_symbols(): void
    {
        $this->actingAs($this->organizer, 'api')
            ->postJson("/api/events/{$this->event->id_event}/ticket-categories", $this->payload([
                'nama_kategori' => 'VIP #1',
                'deskripsi' => 'Diskon 50%',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.nama_kategori.0', 'Nama kategori tidak boleh memakai simbol !@#$%^&*().')
            ->assertJsonValidationErrors('deskripsi');
    }

    public function test_create_validates_price_quota_limit_and_sale_period(): void
    {
        $this->actingAs($this->organizer, 'api')
            ->postJson($this->url(), $this->payload([
                'nama_kategori' => '',
                'harga' => -1,
                'kuota' => 0,
                'maks_per_pesanan' => 11,
                'akhir_jual' => now()->subDays(2)->format('Y-m-d H:i:s'),
            ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.nama_kategori.0', 'Nama kategori wajib diisi.')
            ->assertJsonPath('errors.harga.0', 'Harga tidak boleh negatif.')
            ->assertJsonPath('errors.kuota.0', 'Kuota minimal 1 tiket.')
            ->assertJsonPath('errors.maks_per_pesanan.0', 'Maksimal tiket per pesanan harus antara 1 dan 10.')
            ->assertJsonPath('errors.akhir_jual.0', 'Akhir penjualan harus setelah mulai penjualan.');
    }

    public function test_sale_must_end_before_event_starts_and_name_must_be_unique(): void
    {
        $this->makeCategory();
        $this->actingAs($this->organizer, 'api');

        $this->postJson($this->url(), $this->payload([
            'nama_kategori' => 'Regular',
            'akhir_jual' => now()->addDays(31)->format('Y-m-d H:i:s'),
        ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.akhir_jual.0', sprintf(
                'Akhir penjualan tidak boleh melewati tanggal mulai event (%s).',
                $this->event->tanggal_mulai->format('d-m-Y H:i'),
            ));

        $this->postJson($this->url(), $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('errors.nama_kategori.0', 'Nama kategori sudah dipakai pada event ini.');

        // Nama yang sama boleh dipakai di event lain.
        $lain = $this->makeEvent(['judul' => 'Event Lain']);
        $this->postJson("/api/events/{$lain->id_event}/ticket-categories", $this->payload())->assertCreated();
    }

    public function test_sale_cannot_start_before_today(): void
    {
        $this->actingAs($this->organizer, 'api');

        foreach (['1990-01-01 10:00:00', today()->subMinute()->format('Y-m-d H:i:s')] as $mulai) {
            $this->postJson($this->url(), $this->payload(['mulai_jual' => $mulai]))
                ->assertStatus(422)
                ->assertJsonPath('errors.mulai_jual.0', 'Mulai penjualan tidak boleh sebelum hari ini.');
        }
    }

    public function test_only_event_owner_can_create_ticket_category(): void
    {
        $this->actingAs($this->otherOrganizer, 'api')->postJson($this->url(), $this->payload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Anda tidak memiliki akses ke event ini.');
        $this->actingAs($this->penonton, 'api')->postJson($this->url(), $this->payload())->assertForbidden();
    }

    // ---------- Read & Search ----------

    public function test_list_shows_sale_status_and_hides_inactive_categories_from_users(): void
    {
        $this->makeCategory(['nama_kategori' => 'VIP', 'harga' => 750000]);
        $this->makeCategory(['nama_kategori' => 'Presale', 'harga' => 250000, 'kuota' => 10, 'terjual' => 10]);
        $this->makeCategory(['nama_kategori' => 'Regular', 'harga' => 400000,
            'mulai_jual' => now()->addDays(3)->format('Y-m-d H:i:s')]);
        $this->makeCategory(['nama_kategori' => 'Nonaktif', 'harga' => 100000, 'is_active' => false]);

        $this->actingAs($this->penonton, 'api')
            ->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.nama_kategori', 'Presale')
            ->assertJsonPath('data.0.status_penjualan', TicketCategory::HABIS)
            ->assertJsonPath('data.1.status_penjualan', TicketCategory::BELUM_DIJUAL)
            ->assertJsonPath('data.2.status_penjualan', TicketCategory::DIJUAL);

        $this->actingAs($this->organizer, 'api');
        $this->getJson($this->url())->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.status_penjualan', TicketCategory::DITUTUP);
        $this->getJson($this->url().'?q=pre')->assertJsonCount(1, 'data');
        $this->getJson($this->url().'?status=DITUTUP')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nama_kategori', 'Nonaktif');
        $this->getJson($this->url().'?status=SALAH')->assertStatus(422);
    }

    public function test_categories_of_draft_event_are_hidden_from_other_users(): void
    {
        $draft = $this->makeEvent(['status' => Event::DRAFT]);
        $url = "/api/events/{$draft->id_event}/ticket-categories";

        $this->actingAs($this->penonton, 'api')->getJson($url)->assertNotFound();
        $this->actingAs($this->organizer, 'api')->getJson($url)->assertOk();
    }

    // ---------- Update ----------

    public function test_owner_can_update_and_deactivate_category(): void
    {
        $category = $this->makeCategory();

        $this->actingAs($this->organizer, 'api')
            ->putJson("/api/ticket-categories/{$category->id_kategori_tiket}", $this->payload([
                'nama_kategori' => 'VIP',
                'harga' => 800000,
                'is_active' => false,
            ]))
            ->assertOk()
            ->assertJsonPath('message', 'Kategori tiket berhasil diperbarui.')
            ->assertJsonPath('data.harga', 800000)
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.status_penjualan', TicketCategory::DITUTUP);

        $this->actingAs($this->otherOrganizer, 'api')
            ->putJson("/api/ticket-categories/{$category->id_kategori_tiket}", $this->payload())
            ->assertForbidden();
    }

    public function test_update_keeps_saved_past_sale_start_but_rejects_another_past_date(): void
    {
        $mulai = today()->subDays(10)->setTime(10, 0);
        $category = $this->makeCategory(['mulai_jual' => $mulai->format('Y-m-d H:i:s')]);
        $url = "/api/ticket-categories/{$category->id_kategori_tiket}";
        $this->actingAs($this->organizer, 'api');

        $this->putJson($url, $this->payload(['mulai_jual' => $mulai->format('Y-m-d H:i:s'), 'kuota' => 300]))
            ->assertOk()
            ->assertJsonPath('data.kuota', 300);
        $this->putJson($url, $this->payload(['mulai_jual' => $mulai->addDay()->format('Y-m-d H:i:s')]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('mulai_jual');
    }

    public function test_update_rejects_quota_below_sold_and_price_change_after_orders(): void
    {
        $category = $this->makeCategory(['terjual' => 50]);
        $this->makeOrder($category);
        $url = "/api/ticket-categories/{$category->id_kategori_tiket}";

        $this->actingAs($this->organizer, 'api')
            ->putJson($url, $this->payload(['kuota' => 40, 'harga' => 900000]))
            ->assertStatus(422)
            ->assertJsonPath('errors.kuota.0', 'Kuota tidak boleh lebih kecil dari jumlah tiket terjual (50).')
            ->assertJsonPath('errors.harga.0', 'Harga tidak dapat diubah karena kategori ini sudah memiliki pesanan.');

        // Harga tetap dan kuota >= terjual tetap boleh disimpan.
        $this->actingAs($this->organizer, 'api')
            ->putJson($url, $this->payload(['kuota' => 50]))
            ->assertOk()
            ->assertJsonPath('data.sisa_kuota', 0)
            ->assertJsonPath('data.status_penjualan', TicketCategory::HABIS);
    }

    // ---------- Delete ----------

    public function test_owner_can_delete_category_without_orders(): void
    {
        $category = $this->makeCategory();
        $url = "/api/ticket-categories/{$category->id_kategori_tiket}";

        $this->actingAs($this->otherOrganizer, 'api')->deleteJson($url)->assertForbidden();

        $this->actingAs($this->organizer, 'api')
            ->deleteJson($url)
            ->assertOk()
            ->assertJsonPath('message', 'Kategori tiket berhasil dihapus.');
        $this->assertDatabaseMissing('ticket_categories', ['id_kategori_tiket' => $category->id_kategori_tiket]);
    }

    public function test_delete_is_rejected_when_category_has_orders(): void
    {
        $category = $this->makeCategory();
        $this->makeOrder($category, Order::DIBATALKAN);

        $this->actingAs($this->organizer, 'api')
            ->deleteJson("/api/ticket-categories/{$category->id_kategori_tiket}")
            ->assertStatus(409);
        $this->assertDatabaseHas('ticket_categories', ['id_kategori_tiket' => $category->id_kategori_tiket]);
    }
}
