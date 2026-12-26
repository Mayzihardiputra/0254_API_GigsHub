<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OrganizerOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $organizer;
    private User $otherOrganizer;
    private User $budi;
    private User $sari;
    private Event $rock;
    private TicketCategory $vip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizer = $this->makeUser('Organizer Satu', User::ROLE_ORGANIZER);
        $this->otherOrganizer = $this->makeUser('Organizer Dua', User::ROLE_ORGANIZER);
        $this->budi = $this->makeUser('Budi Santoso', User::ROLE_USER);
        $this->sari = $this->makeUser('Sari Dewi', User::ROLE_USER);
        $this->rock = $this->makeEvent('Jakarta Rock Night');
        $this->vip = $this->makeCategory($this->rock);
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

    private function makeEvent(string $judul, ?User $organizer = null): Event
    {
        return Event::create([
            'id_organizer' => ($organizer ?? $this->organizer)->id_user,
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

    private function makeCategory(Event $event): TicketCategory
    {
        return $event->ticketCategories()->create([
            'nama_kategori' => 'VIP',
            'harga' => 100000,
            'kuota' => 100,
            'terjual' => 0,
            'maks_per_pesanan' => 5,
            'mulai_jual' => now()->subDay(),
            'akhir_jual' => now()->addDays(29),
        ]);
    }

    private function makeOrder(User $user, int $jumlah, array $override = [], ?TicketCategory $category = null): Order
    {
        $category ??= $this->vip;
        $status = $override['status_order'] ?? Order::LUNAS;

        $order = Order::create(array_merge([
            'kode_order' => 'GH-TEST-'.uniqid(),
            'id_user' => $user->id_user,
            'id_kategori_tiket' => $category->id_kategori_tiket,
            'jumlah_tiket' => $jumlah,
            'harga_satuan' => $category->harga,
            'total_harga' => $jumlah * $category->harga,
            'status_order' => $status,
            'batas_pembayaran' => now()->addMinutes(30),
            'kode_eticket' => $status === Order::LUNAS ? 'ETK-'.strtoupper(bin2hex(random_bytes(4))) : null,
        ], $override));

        return $order->refresh();
    }

    private function url(?Event $event = null): string
    {
        return '/api/organizer/events/'.($event ?? $this->rock)->id_event.'/orders';
    }

    private function checkIn(mixed $kode, array $extra = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->organizer, 'api')
            ->patchJson('/api/organizer/orders/check-in', ['kode_eticket' => $kode, ...$extra]);
    }

    // ---------- Daftar pesanan ----------

    public function test_organizer_sees_orders_of_the_event_with_buyer_name(): void
    {
        $budi = $this->makeOrder($this->budi, 2);
        $hidden = $this->makeOrder($this->sari, 1, ['status_order' => Order::DIBATALKAN, 'is_hidden' => true]);
        $this->makeOrder($this->sari, 1, category: $this->makeCategory($this->makeEvent('Event Lain')));

        $this->actingAs($this->organizer, 'api')->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.items.0.id_order', $hidden->id_order)
            ->assertJsonPath('data.items.1.id_order', $budi->id_order)
            ->assertJsonPath('data.items.1.nama_pemesan', 'Budi Santoso')
            ->assertJsonPath('data.items.1.kategori_tiket.nama_kategori', 'VIP');
    }

    public function test_summary_counts_paid_tickets_only_and_ignores_filters(): void
    {
        $this->makeOrder($this->budi, 2, ['status_checkin' => Order::CHECKIN_SUDAH, 'waktu_checkin' => now()]);
        $this->makeOrder($this->sari, 3);
        $this->makeOrder($this->sari, 4, ['status_order' => Order::MENUNGGU_PEMBAYARAN]);
        $this->makeOrder($this->sari, 1, ['status_order' => Order::DIBATALKAN]);

        $this->actingAs($this->organizer, 'api')->getJson($this->url().'?q=tidak-ada')
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.ringkasan', ['tiket_terjual' => 5, 'pendapatan' => 500000, 'tiket_checkin' => 2]);
    }

    public function test_orders_can_be_searched_and_filtered(): void
    {
        $masuk = $this->makeOrder($this->budi, 1, ['status_checkin' => Order::CHECKIN_SUDAH, 'waktu_checkin' => now()]);
        $belum = $this->makeOrder($this->sari, 1);
        $tunggu = $this->makeOrder($this->budi, 1, ['status_order' => Order::MENUNGGU_PEMBAYARAN]);
        $this->actingAs($this->organizer, 'api');

        $ids = fn (string $query) => $this->getJson($this->url().$query)->assertOk()->json('data.items.*.id_order');

        $this->assertSame([$tunggu->id_order, $masuk->id_order], $ids('?q=budi'));
        $this->assertSame([$belum->id_order], $ids('?q='.$belum->kode_order));
        $this->assertSame([$tunggu->id_order], $ids('?status=MENUNGGU_PEMBAYARAN'));
        $this->assertSame([$masuk->id_order], $ids('?status_checkin=SUDAH'));
        $this->assertSame([$belum->id_order], $ids('?status_checkin=BELUM'));
        $this->assertSame([], $ids('?q=budi&status_checkin=BELUM'));
        $this->getJson($this->url().'?status_checkin=NGAWUR')->assertUnprocessable();
    }

    public function test_only_the_event_owner_can_see_its_orders(): void
    {
        $this->getJson($this->url())->assertUnauthorized();
        $this->actingAs($this->otherOrganizer, 'api')->getJson($this->url())->assertForbidden();
        $this->actingAs($this->budi, 'api')->getJson($this->url())->assertForbidden();
    }

    public function test_buyer_name_is_not_included_in_user_history(): void
    {
        $this->makeOrder($this->budi, 1);

        $this->actingAs($this->budi, 'api')->getJson('/api/orders')
            ->assertOk()->assertJsonMissingPath('data.items.0.nama_pemesan')->assertJsonMissingPath('data.ringkasan');
    }

    // ---------- Ringkasan Dasbor ----------

    public function test_dashboard_summary_covers_all_own_active_events(): void
    {
        $jazz = $this->makeCategory($this->makeEvent('Bandung Jazz'));
        $foreign = $this->makeCategory($this->makeEvent('Event Organizer Lain', $this->otherOrganizer));
        $this->makeEvent('Event Terhapus')->update(['is_active' => false]);

        $this->makeOrder($this->budi, 2, ['status_checkin' => Order::CHECKIN_SUDAH, 'waktu_checkin' => now()]);
        $this->makeOrder($this->sari, 3, category: $jazz);
        $this->makeOrder($this->sari, 4, ['status_order' => Order::MENUNGGU_PEMBAYARAN], $jazz);
        $this->makeOrder($this->sari, 5, category: $foreign);

        $this->actingAs($this->organizer, 'api')->getJson('/api/organizer/summary')
            ->assertOk()
            ->assertJsonPath('data', [
                'jumlah_event' => 2, 'tiket_terjual' => 5, 'pendapatan' => 500000, 'tiket_checkin' => 2,
            ]);
    }

    public function test_dashboard_summary_is_zero_for_new_organizer_and_closed_to_users(): void
    {
        $this->getJson('/api/organizer/summary')->assertUnauthorized();
        $this->actingAs($this->budi, 'api')->getJson('/api/organizer/summary')->assertForbidden();
        $this->actingAs($this->otherOrganizer, 'api')->getJson('/api/organizer/summary')
            ->assertOk()
            ->assertJsonPath('data', [
                'jumlah_event' => 0, 'tiket_terjual' => 0, 'pendapatan' => 0, 'tiket_checkin' => 0,
            ]);
    }

    // ---------- Check-in ----------

    public function test_check_in_records_time_and_returns_buyer_data(): void
    {
        $this->travelTo(now()->setTime(17, 30));
        $order = $this->makeOrder($this->budi, 2);

        $this->checkIn($order->kode_eticket, ['id_event' => $this->rock->id_event])
            ->assertOk()
            ->assertJsonPath('message', 'Check-in berhasil.')
            ->assertJsonPath('data.nama_pemesan', 'Budi Santoso')
            ->assertJsonPath('data.jumlah_tiket', 2)
            ->assertJsonPath('data.kategori_tiket.nama_kategori', 'VIP')
            ->assertJsonPath('data.status_checkin', 'SUDAH')
            ->assertJsonPath('data.waktu_checkin', now()->format('Y-m-d H:i:s'));

        $this->assertSame(Order::CHECKIN_SUDAH, $order->refresh()->status_checkin);
    }

    public function test_typed_code_may_use_lowercase_and_spaces(): void
    {
        $order = $this->makeOrder($this->budi, 1);

        $this->checkIn(' '.strtolower($order->kode_eticket).' ')->assertOk();
    }

    public function test_same_eticket_cannot_check_in_twice(): void
    {
        $this->travelTo(now()->setTime(17, 30));
        $order = $this->makeOrder($this->budi, 1);
        $this->checkIn($order->kode_eticket)->assertOk();
        $first = $order->refresh()->waktu_checkin;
        $this->travel(10)->minutes();

        $this->checkIn($order->kode_eticket)
            ->assertConflict()
            ->assertJsonPath('message', "E-Ticket sudah dipakai check-in pada {$first->format('d-m-Y H:i')}.");
        $this->assertTrue($first->equalTo($order->refresh()->waktu_checkin));
    }

    public function test_unknown_code_and_eticket_of_other_organizer_look_the_same(): void
    {
        $category = $this->makeCategory($this->makeEvent('Event Organizer Lain', $this->otherOrganizer));
        $foreign = $this->makeOrder($this->budi, 1, category: $category);
        $message = 'Kode E-Ticket tidak ditemukan pada event milik Anda.';

        $this->checkIn('ETK-00000000')->assertNotFound()->assertJsonPath('message', $message);
        $this->checkIn($foreign->kode_eticket)->assertNotFound()->assertJsonPath('message', $message);
        $this->assertSame(Order::CHECKIN_BELUM, $foreign->refresh()->status_checkin);
    }

    public function test_eticket_of_another_own_event_is_rejected_at_this_gate(): void
    {
        $order = $this->makeOrder($this->budi, 1, category: $this->makeCategory($this->makeEvent('Bandung Jazz')));

        $this->checkIn($order->kode_eticket, ['id_event' => $this->rock->id_event])
            ->assertConflict()->assertJsonPath('message', 'E-Ticket ini untuk event lain: Bandung Jazz.');
        $this->assertSame(Order::CHECKIN_BELUM, $order->refresh()->status_checkin);
    }

    public function test_check_in_is_rejected_when_unpaid_or_event_cancelled(): void
    {
        // Kode hanya terbit saat LUNAS; kondisi ini dibuat manual untuk memastikan aturannya tetap dijaga.
        $unpaid = $this->makeOrder($this->budi, 1, [
            'status_order' => Order::MENUNGGU_PEMBAYARAN, 'kode_eticket' => 'ETK-AAAAAAAA',
        ]);
        $this->checkIn($unpaid->kode_eticket)->assertConflict();

        $paid = $this->makeOrder($this->budi, 1);
        $this->rock->update(['status' => Event::DIBATALKAN]);
        $this->checkIn($paid->kode_eticket)->assertConflict();
        $this->assertSame(Order::CHECKIN_BELUM, $paid->refresh()->status_checkin);
    }

    public function test_check_in_requires_code_and_organizer_role(): void
    {
        $order = $this->makeOrder($this->budi, 1);

        $this->checkIn('  ')->assertUnprocessable()
            ->assertJsonPath('errors.kode_eticket.0', 'Kode E-Ticket wajib diisi.');
        $this->checkIn(['x'])->assertUnprocessable();
        $this->checkIn($order->kode_eticket, as: $this->budi)->assertForbidden();
        $this->assertSame(Order::CHECKIN_BELUM, $order->refresh()->status_checkin);
    }
}
