<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Lineup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LineupTest extends TestCase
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

    /** Event berlangsung 2027-03-10 18:00 s.d. 23:00. */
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
            'tanggal_mulai' => '2027-03-10 18:00:00',
            'tanggal_selesai' => '2027-03-10 23:00:00',
            'status' => Event::PUBLISHED,
        ], $override));
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'nama_artis' => 'Seringai',
            'genre' => 'Metal',
            'panggung' => 'Main Stage',
            'waktu_mulai' => '2027-03-10 19:00:00',
            'waktu_selesai' => '2027-03-10 20:00:00',
            'urutan_tampil' => 1,
            'deskripsi' => 'Band metal asal Jakarta.',
        ], $override);
    }

    private function makeLineup(array $override = []): Lineup
    {
        return $this->event->lineups()->create($this->payload($override));
    }

    // ---------- Create ----------

    public function test_owner_can_create_lineup(): void
    {
        $this->actingAs($this->organizer, 'api')
            ->postJson("/api/events/{$this->event->id_event}/lineups", $this->payload())
            ->assertCreated()
            ->assertJsonPath('message', 'Lineup berhasil ditambahkan.')
            ->assertJsonPath('data.nama_artis', 'Seringai')
            ->assertJsonPath('data.waktu_mulai', '2027-03-10 19:00:00');

        $this->assertDatabaseHas('lineups', ['id_event' => $this->event->id_event, 'nama_artis' => 'Seringai']);
    }

    public function test_create_lineup_validates_required_fields_and_time_order(): void
    {
        $this->actingAs($this->organizer, 'api')
            ->postJson("/api/events/{$this->event->id_event}/lineups", $this->payload([
                'nama_artis' => '',
                'waktu_selesai' => '2027-03-10 19:00:00',
                'urutan_tampil' => 0,
            ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.nama_artis.0', 'Nama artis wajib diisi.')
            ->assertJsonPath('errors.waktu_selesai.0', 'Waktu selesai harus lebih besar dari waktu mulai.')
            ->assertJsonPath('errors.urutan_tampil.0', 'Urutan tampil minimal 1.');
    }

    public function test_lineup_must_be_within_event_schedule(): void
    {
        $post = fn (string $mulai, string $selesai) => $this->actingAs($this->organizer, 'api')
            ->postJson("/api/events/{$this->event->id_event}/lineups", $this->payload([
                'waktu_mulai' => $mulai,
                'waktu_selesai' => $selesai,
            ]));

        $post('2027-03-10 17:59:00', '2027-03-10 19:00:00')
            ->assertStatus(422)
            ->assertJsonPath('errors.waktu_mulai.0', 'Waktu mulai tidak boleh lebih awal dari mulainya event (10-03-2027 18:00).')
            ->assertJsonMissingPath('errors.waktu_selesai');
        $post('2027-03-10 22:30:00', '2027-03-10 23:01:00')
            ->assertStatus(422)
            ->assertJsonPath('errors.waktu_selesai.0', 'Waktu selesai tidak boleh melewati akhir event (10-03-2027 23:00).')
            ->assertJsonMissingPath('errors.waktu_mulai');
        $post('2027-03-11 19:00:00', '2027-03-11 20:00:00')
            ->assertStatus(422)
            ->assertJsonPath('errors.waktu_mulai.0', 'Waktu mulai harus sebelum event berakhir (10-03-2027 23:00).');

        $post('2027-03-10 18:00:00', '2027-03-10 23:00:00')->assertCreated();
    }

    public function test_text_fields_reject_symbols_but_accept_numbers(): void
    {
        $post = fn (string $nama, string $genre, string $panggung, string $deskripsi) => $this->actingAs($this->organizer, 'api')
            ->postJson("/api/events/{$this->event->id_event}/lineups", $this->payload([
                'nama_artis' => $nama, 'genre' => $genre, 'panggung' => $panggung, 'deskripsi' => $deskripsi,
            ]));

        foreach (str_split('!@#$%^&*()') as $symbol) {
            $post("Band{$symbol}", "Rock{$symbol}", "Stage{$symbol}", "Seru{$symbol}")
                ->assertStatus(422)
                ->assertJsonPath('errors.nama_artis.0', 'Nama artis tidak boleh memakai simbol !@#$%^&*().')
                ->assertJsonPath('errors.genre.0', 'Genre tidak boleh memakai simbol !@#$%^&*().')
                ->assertJsonPath('errors.panggung.0', 'Panggung tidak boleh memakai simbol !@#$%^&*().')
                ->assertJsonPath('errors.deskripsi.0', 'Deskripsi tidak boleh memakai simbol !@#$%^&*().');
        }

        $post("Maliq n D'Essentials 21", 'Pop 90-an', 'Stage 2', 'Tampil ke-2, 60 menit.')->assertCreated();
    }

    public function test_lineup_cannot_overlap_on_same_stage(): void
    {
        $this->makeLineup();

        $this->actingAs($this->organizer, 'api');

        $this->postJson("/api/events/{$this->event->id_event}/lineups", $this->payload([
            'nama_artis' => 'Burgerkill',
            'waktu_mulai' => '2027-03-10 19:30:00',
            'waktu_selesai' => '2027-03-10 20:30:00',
            'urutan_tampil' => 2,
        ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.waktu_mulai.0', 'Jadwal bentrok dengan Seringai di panggung Main Stage (19:00–20:00).');

        // Panggung berbeda boleh di jam yang sama, dan jadwal yang bersambung (20:00) tidak dianggap bentrok.
        $this->postJson("/api/events/{$this->event->id_event}/lineups", $this->payload([
            'nama_artis' => 'Burgerkill', 'panggung' => 'Second Stage',
            'waktu_mulai' => '2027-03-10 19:30:00', 'waktu_selesai' => '2027-03-10 20:30:00',
        ]))->assertCreated();
        $this->postJson("/api/events/{$this->event->id_event}/lineups", $this->payload([
            'nama_artis' => 'The Upstairs', 'urutan_tampil' => 2,
            'waktu_mulai' => '2027-03-10 20:00:00', 'waktu_selesai' => '2027-03-10 21:00:00',
        ]))->assertCreated();
    }

    public function test_only_event_owner_can_create_lineup(): void
    {
        $url = "/api/events/{$this->event->id_event}/lineups";

        $this->actingAs($this->otherOrganizer, 'api')->postJson($url, $this->payload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Anda tidak memiliki akses ke event ini.');
        $this->actingAs($this->penonton, 'api')->postJson($url, $this->payload())->assertForbidden();
    }

    // ---------- Read & Search ----------

    public function test_lineups_are_sorted_and_searchable(): void
    {
        $this->makeLineup(['nama_artis' => 'Seringai', 'waktu_mulai' => '2027-03-10 21:00:00',
            'waktu_selesai' => '2027-03-10 22:00:00', 'urutan_tampil' => 3]);
        $this->makeLineup(['nama_artis' => 'The Upstairs', 'genre' => 'New Wave', 'urutan_tampil' => 1]);
        $this->makeLineup(['nama_artis' => 'Burgerkill', 'panggung' => 'Second Stage', 'urutan_tampil' => 2]);

        $url = "/api/events/{$this->event->id_event}/lineups";
        $this->actingAs($this->penonton, 'api');

        $this->getJson($url)->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.nama_artis', 'The Upstairs')
            ->assertJsonPath('data.1.nama_artis', 'Burgerkill')
            ->assertJsonPath('data.2.nama_artis', 'Seringai');

        $this->getJson("$url?q=wave")->assertJsonCount(1, 'data')->assertJsonPath('data.0.nama_artis', 'The Upstairs');
        $this->getJson("$url?panggung=Second Stage")->assertJsonCount(1, 'data');
        $this->getJson("$url?q=tidak-ada")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_lineups_of_draft_event_are_hidden_from_other_users(): void
    {
        $draft = $this->makeEvent(['status' => Event::DRAFT]);

        $this->actingAs($this->penonton, 'api')->getJson("/api/events/{$draft->id_event}/lineups")->assertNotFound();
        $this->actingAs($this->organizer, 'api')->getJson("/api/events/{$draft->id_event}/lineups")->assertOk();
    }

    // ---------- Update ----------

    public function test_owner_can_update_lineup_without_clashing_with_itself(): void
    {
        $lineup = $this->makeLineup();

        $this->actingAs($this->organizer, 'api')
            ->putJson("/api/lineups/{$lineup->id_lineup}", $this->payload([
                'waktu_selesai' => '2027-03-10 20:15:00',
                'urutan_tampil' => 5,
            ]))
            ->assertOk()
            ->assertJsonPath('message', 'Lineup berhasil diperbarui.')
            ->assertJsonPath('data.waktu_selesai', '2027-03-10 20:15:00')
            ->assertJsonPath('data.urutan_tampil', 5);

        $this->actingAs($this->otherOrganizer, 'api')
            ->putJson("/api/lineups/{$lineup->id_lineup}", $this->payload())
            ->assertForbidden();
    }

    // ---------- Delete ----------

    public function test_owner_can_delete_lineup_but_not_on_finished_event(): void
    {
        $lineup = $this->makeLineup();
        $other = $this->makeLineup(['nama_artis' => 'Burgerkill', 'panggung' => 'Second Stage']);

        $this->actingAs($this->otherOrganizer, 'api')->deleteJson("/api/lineups/{$lineup->id_lineup}")->assertForbidden();

        $this->actingAs($this->organizer, 'api')
            ->deleteJson("/api/lineups/{$lineup->id_lineup}")
            ->assertOk()
            ->assertJsonPath('message', 'Lineup berhasil dihapus.');
        $this->assertDatabaseMissing('lineups', ['id_lineup' => $lineup->id_lineup]);

        $this->event->update(['status' => Event::SELESAI]);
        $this->actingAs($this->organizer, 'api')
            ->deleteJson("/api/lineups/{$other->id_lineup}")
            ->assertStatus(409);
    }

    public function test_lineup_of_deleted_event_is_not_found(): void
    {
        $lineup = $this->makeLineup();
        $this->event->update(['is_active' => false]);

        $this->actingAs($this->organizer, 'api')
            ->putJson("/api/lineups/{$lineup->id_lineup}", $this->payload())
            ->assertNotFound();
        $this->actingAs($this->organizer, 'api')
            ->getJson("/api/events/{$this->event->id_event}/lineups")
            ->assertNotFound();
    }
}
