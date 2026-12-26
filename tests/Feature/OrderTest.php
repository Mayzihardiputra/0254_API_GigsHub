<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private User $organizer;
    private User $budi;
    private User $sari;
    private Event $event;
    private TicketCategory $vip;

    protected function setUp(): void
    {
        parent::setUp();

        // Waktu dibekukan agar batas pembayaran dan hitung mundur dapat diperiksa tepat.
        $this->travelTo(now()->setTime(10, 0));

        $this->organizer = $this->makeUser('org@gigshub.test', User::ROLE_ORGANIZER);
        $this->budi = $this->makeUser('budi@gmail.com', User::ROLE_USER);
        $this->sari = $this->makeUser('sari@gmail.com', User::ROLE_USER);
        $this->event = $this->makeEvent('Jakarta Rock Night');
        $this->vip = $this->makeCategory($this->event);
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

    private function makeEvent(string $judul): Event
    {
        return Event::create([
            'id_organizer' => $this->organizer->id_user,
            'judul' => $judul,
            'deskripsi' => 'Konser tahunan.',
            'genre' => 'Rock',
            'nama_venue' => 'Istora Senayan',
            'kota' => 'Jakarta',
            'alamat_venue' => 'Jl. Pintu Satu Senayan',
            'tanggal_mulai' => now()->addDays(30)->setTime(18, 0),
            'tanggal_selesai' => now()->addDays(30)->setTime(23, 0),
            'status' => Event::PUBLISHED,
        ]);
    }

    private function makeCategory(Event $event, array $override = []): TicketCategory
    {
        return $event->ticketCategories()->create(array_merge([
            'nama_kategori' => 'VIP',
            'harga' => 750000,
            'kuota' => 10,
            'terjual' => 0,
            'maks_per_pesanan' => 4,
            'mulai_jual' => now()->subDay(),
            'akhir_jual' => now()->addDays(29),
        ], $override));
    }

    private function order(int $jumlah = 2, ?User $user = null, ?TicketCategory $category = null): TestResponse
    {
        return $this->actingAs($user ?? $this->budi, 'api')->postJson('/api/orders', [
            'id_kategori_tiket' => ($category ?? $this->vip)->id_kategori_tiket,
            'jumlah_tiket' => $jumlah,
        ]);
    }

    private function newOrder(int $jumlah = 2, ?User $user = null, ?TicketCategory $category = null): Order
    {
        return Order::findOrFail($this->order($jumlah, $user, $category)->assertCreated()->json('data.id_order'));
    }

    private function terjual(): int
    {
        return $this->vip->refresh()->terjual;
    }

    // ---------- Create ----------

    public function test_user_can_order_tickets_and_quota_is_reserved(): void
    {
        $this->order(2)
            ->assertCreated()
            ->assertJsonPath('data.status_order', Order::MENUNGGU_PEMBAYARAN)
            ->assertJsonPath('data.jumlah_tiket', 2)
            ->assertJsonPath('data.harga_satuan', 750000)
            ->assertJsonPath('data.total_harga', 1500000)
            ->assertJsonPath('data.batas_pembayaran', now()->addMinutes(30)->format('Y-m-d H:i:s'))
            ->assertJsonPath('data.sisa_detik_pembayaran', 1800)
            ->assertJsonPath('data.kode_eticket', null)
            ->assertJsonPath('data.kategori_tiket.nama_kategori', 'VIP')
            ->assertJsonPath('data.event.judul', 'Jakarta Rock Night');

        $order = Order::sole();
        $this->assertSame(sprintf('GH-%s-%04d', now()->format('Ymd'), $order->id_order), $order->kode_order);
        $this->assertSame(2, $this->terjual());
    }

    public function test_order_input_is_validated(): void
    {
        $this->actingAs($this->budi, 'api')->postJson('/api/orders', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.id_kategori_tiket.0', 'Kategori tiket wajib dipilih.')
            ->assertJsonPath('errors.jumlah_tiket.0', 'Jumlah tiket wajib diisi.');

        $this->order(0)->assertUnprocessable()->assertJsonPath('errors.jumlah_tiket.0', 'Jumlah tiket minimal 1.');
        $this->order(5)->assertUnprocessable()->assertJsonPath('errors.jumlah_tiket.0', 'Maksimal 4 tiket per pesanan.');

        $this->assertSame(0, $this->terjual());
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_order_cannot_exceed_remaining_quota(): void
    {
        $this->vip->update(['terjual' => 8]);

        $this->order(3)->assertConflict()->assertJsonPath('message', 'Kuota tiket tidak mencukupi. Sisa 2 tiket.');
        $this->order(2)->assertCreated();
        $this->order(1)->assertConflict()->assertJsonPath('message', 'Tiket kategori ini sudah habis terjual.');

        $this->assertSame(10, $this->terjual());
    }

    public function test_order_is_rejected_outside_sales_period_or_when_event_is_not_published(): void
    {
        $belum = $this->makeCategory($this->event, ['nama_kategori' => 'Regular', 'mulai_jual' => now()->addDay()]);
        $lewat = $this->makeCategory($this->event, ['nama_kategori' => 'Presale', 'akhir_jual' => now()->subHour()]);
        $nonaktif = $this->makeCategory($this->event, ['nama_kategori' => 'Tribun', 'is_active' => false]);

        $this->order(1, category: $belum)->assertConflict()
            ->assertJsonPath('message', 'Penjualan tiket kategori ini belum dibuka.');
        $this->order(1, category: $lewat)->assertConflict()
            ->assertJsonPath('message', 'Penjualan tiket kategori ini sudah ditutup.');
        $this->order(1, category: $nonaktif)->assertConflict();

        foreach ([Event::DRAFT, Event::DIBATALKAN, Event::SELESAI] as $status) {
            $this->event->update(['status' => $status]);
            $this->order(1)->assertConflict()->assertJsonPath('message', 'Tiket event ini tidak tersedia untuk dipesan.');
        }

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_price_is_kept_when_category_price_changes_later(): void
    {
        $order = $this->newOrder(1);
        $this->vip->update(['harga' => 900000]);

        $this->getJson("/api/orders/{$order->id_order}")->assertOk()->assertJsonPath('data.total_harga', 750000);
    }

    // ---------- Akses ----------

    public function test_orders_require_login_and_user_role(): void
    {
        $this->getJson('/api/orders')->assertUnauthorized();
        $this->order(1, $this->organizer)->assertForbidden();
    }

    public function test_user_cannot_access_orders_of_other_users(): void
    {
        $url = '/api/orders/'.$this->newOrder()->id_order;
        $this->actingAs($this->sari, 'api');

        $this->getJson($url)->assertForbidden();
        $this->patchJson("$url/pay")->assertForbidden();
        $this->patchJson("$url/cancel")->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->getJson('/api/orders')->assertOk()->assertJsonPath('data.total', 0);

        $this->assertSame(Order::MENUNGGU_PEMBAYARAN, Order::sole()->status_order);
    }

    // ---------- Read & Search ----------

    public function test_order_history_can_be_searched_and_filtered(): void
    {
        $jazz = $this->makeCategory($this->makeEvent('Bandung Jazz Evening'));
        $first = $this->newOrder(1);
        $second = $this->newOrder(1, category: $jazz);
        $this->patchJson("/api/orders/{$first->id_order}/pay")->assertOk();

        $ids = fn (string $query) => $this->getJson("/api/orders$query")->assertOk()->json('data.items.*.id_order');

        $this->assertSame([$second->id_order, $first->id_order], $ids(''));
        $this->assertSame([$second->id_order], $ids('?q=jazz'));
        $this->assertSame([$first->id_order], $ids('?q='.$first->kode_order));
        $this->assertSame([$first->id_order], $ids('?status=LUNAS'));
        $this->assertSame([], $ids('?q=jazz&status=LUNAS'));
        $this->getJson('/api/orders?status=NGAWUR')->assertUnprocessable();
    }

    // ---------- Bayar ----------

    public function test_paying_issues_an_eticket_once(): void
    {
        $order = $this->newOrder();

        $this->patchJson("/api/orders/{$order->id_order}/pay")
            ->assertOk()
            ->assertJsonPath('data.status_order', Order::LUNAS)
            ->assertJsonPath('data.tanggal_bayar', now()->format('Y-m-d H:i:s'))
            ->assertJsonPath('data.sisa_detik_pembayaran', 0)
            ->assertJsonPath('data.status_checkin', 'BELUM');

        $code = $order->refresh()->kode_eticket;
        $this->assertMatchesRegularExpression('/^ETK-[0-9A-F]{8}$/', $code);

        $this->patchJson("/api/orders/{$order->id_order}/pay")
            ->assertConflict()->assertJsonPath('message', 'Pesanan sudah dibayar.');
        $this->assertSame($code, $order->refresh()->kode_eticket);
        $this->assertSame(2, $this->terjual());
    }

    public function test_order_of_cancelled_event_cannot_be_paid(): void
    {
        $order = $this->newOrder();
        $this->event->update(['status' => Event::DIBATALKAN]);

        $this->patchJson("/api/orders/{$order->id_order}/pay")->assertConflict();
        $this->assertSame(Order::MENUNGGU_PEMBAYARAN, $order->refresh()->status_order);
    }

    // ---------- Batal ----------

    public function test_cancelling_returns_quota_only_once(): void
    {
        $order = $this->newOrder(3);

        $this->patchJson("/api/orders/{$order->id_order}/cancel")
            ->assertOk()->assertJsonPath('data.status_order', Order::DIBATALKAN);
        $this->assertSame(0, $this->terjual());

        $this->patchJson("/api/orders/{$order->id_order}/cancel")->assertConflict();
        $this->patchJson("/api/orders/{$order->id_order}/pay")
            ->assertConflict()->assertJsonPath('message', 'Pesanan sudah dibatalkan sehingga tidak dapat dibayar.');
        $this->assertSame(0, $this->terjual());
    }

    public function test_paid_order_cannot_be_cancelled(): void
    {
        $order = $this->newOrder();
        $this->patchJson("/api/orders/{$order->id_order}/pay")->assertOk();

        $this->patchJson("/api/orders/{$order->id_order}/cancel")->assertConflict();
        $this->assertSame(2, $this->terjual());
    }

    // ---------- Kedaluwarsa ----------

    public function test_order_can_be_paid_until_just_before_the_deadline(): void
    {
        $order = $this->newOrder();
        $this->travel(29)->minutes();

        $this->patchJson("/api/orders/{$order->id_order}/pay")->assertOk();
    }

    public function test_overdue_order_cannot_be_paid_and_returns_quota_once(): void
    {
        $order = $this->newOrder();
        $this->travel(30)->minutes();

        $this->patchJson("/api/orders/{$order->id_order}/pay")
            ->assertConflict()
            ->assertJsonPath('message', 'Pesanan kedaluwarsa karena batas pembayaran sudah lewat.');

        // Detail langsung menampilkan status terbaru, dan akses berikutnya tidak mengurangi terjual lagi.
        $this->getJson("/api/orders/{$order->id_order}")
            ->assertOk()->assertJsonPath('data.status_order', Order::KEDALUWARSA);
        $this->assertSame(0, $this->terjual());
    }

    public function test_detail_shows_expired_status_on_first_access(): void
    {
        $order = $this->newOrder();
        $this->travel(31)->minutes();

        $this->getJson("/api/orders/{$order->id_order}")
            ->assertOk()->assertJsonPath('data.status_order', Order::KEDALUWARSA);
    }

    public function test_quota_of_unpaid_orders_becomes_available_to_others(): void
    {
        $this->vip->update(['kuota' => 2]);
        $this->newOrder(2);
        $url = "/api/events/{$this->event->id_event}";

        $this->getJson($url)->assertJsonPath('data.ticket_categories.0.status_penjualan', TicketCategory::HABIS);

        $this->travel(31)->minutes();

        $this->getJson($url)->assertJsonPath('data.ticket_categories.0.status_penjualan', TicketCategory::DIJUAL);
        $this->order(2, $this->sari)->assertCreated();
        $this->assertSame(2, $this->terjual());
    }

    public function test_paid_order_never_expires(): void
    {
        $order = $this->newOrder();
        $this->patchJson("/api/orders/{$order->id_order}/pay")->assertOk();
        $this->travel(2)->hours();

        $this->getJson("/api/orders/{$order->id_order}")->assertJsonPath('data.status_order', Order::LUNAS);
        $this->assertSame(2, $this->terjual());
    }

    // ---------- Hapus riwayat ----------

    public function test_only_cancelled_or_expired_orders_can_be_removed_from_history(): void
    {
        $order = $this->newOrder();
        $url = "/api/orders/{$order->id_order}";

        $this->deleteJson($url)->assertConflict()
            ->assertJsonPath('message', 'Pesanan aktif atau lunas tidak dapat dihapus.');

        $this->patchJson("$url/cancel")->assertOk();
        $this->deleteJson($url)->assertOk()->assertJsonPath('message', 'Pesanan dihapus dari riwayat.');

        $this->getJson($url)->assertNotFound();
        $this->getJson('/api/orders')->assertJsonPath('data.total', 0);
        // Baris tetap ada di database untuk laporan Organizer.
        $this->assertTrue($order->refresh()->is_hidden);
    }
}
