<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function registerPayload(array $override = []): array
    {
        return array_merge([
            'nama' => 'Budi Santoso',
            'email' => 'budi@gmail.com',
            'no_telepon' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'USER',
        ], $override);
    }

    private function login(string $email = 'budi@gmail.com', string $password = 'password123')
    {
        return $this->postJson('/api/auth/login', compact('email', 'password'));
    }

    public function test_register_creates_user_with_hashed_password(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role', 'USER')
            ->assertJsonMissingPath('data.password_hash');

        $user = User::where('email', 'budi@gmail.com')->first();
        $this->assertNotEquals('password123', $user->password_hash);
        $this->assertStringStartsWith('$2y$', $user->password_hash);
    }

    public function test_register_rejects_duplicate_email_with_409(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload())->assertCreated();

        $this->postJson('/api/auth/register', $this->registerPayload())
            ->assertStatus(409)
            ->assertJsonPath('message', 'Email sudah terdaftar.');
    }

    public function test_register_validates_input(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload([
            'email' => 'bukan-email',
            'password_confirmation' => 'beda',
            'role' => 'ADMIN',
        ]))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['email', 'password', 'role']);
    }

    public function test_register_rejects_symbols_in_nama_email_and_phone(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload([
            'nama' => 'Budi!#$%',
            'email' => 'budi#$%^@gmail.com',
            'no_telepon' => '+6281234567',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama', 'email', 'no_telepon']);
    }

    public function test_register_accepts_only_alphanumeric_password_of_8_to_20_characters(): void
    {
        $ditolak = [
            'password!' => 'Kata sandi hanya boleh berisi huruf dan angka (tanpa simbol atau spasi).',
            'pass word1' => 'Kata sandi hanya boleh berisi huruf dan angka (tanpa simbol atau spasi).',
            'abc1234' => 'Kata sandi minimal 8 karakter.',
            str_repeat('a', 21) => 'Kata sandi maksimal 20 karakter.',
        ];
        foreach ($ditolak as $password => $pesan) {
            $this->postJson('/api/auth/register', $this->registerPayload([
                'password' => $password, 'password_confirmation' => $password,
            ]))->assertStatus(422)->assertJsonPath('errors.password.0', $pesan);
        }

        $password = str_repeat('a1', 10);
        $this->postJson('/api/auth/register', $this->registerPayload([
            'password' => $password, 'password_confirmation' => $password,
        ]))->assertCreated();
    }

    public function test_register_accepts_common_name_and_email_formats(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload([
            'nama' => "M. Rizki Al-Fatih",
            'email' => 'm.rizki_al-fatih@gmail.com',
            'no_telepon' => '081234567890',
        ]))->assertCreated();
    }

    public function test_login_returns_tokens_and_role(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload(['role' => 'ORGANIZER']));

        $this->login()
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', 3600)
            ->assertJsonPath('data.user.role', 'ORGANIZER')
            ->assertJsonStructure(['data' => ['access_token', 'refresh_token', 'refresh_expires_at']]);
    }

    public function test_login_with_wrong_password_returns_generic_401(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload());

        $this->login('budi@gmail.com', 'salah12345')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Email atau kata sandi salah.');
        $this->login('tidakada@gmail.com', 'password123')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Email atau kata sandi salah.');
    }

    public function test_login_is_limited_to_five_attempts_per_minute(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload());
        $this->freezeTime();

        foreach (range(1, 5) as $percobaan) {
            $this->login('budi@gmail.com', 'salah12345')->assertUnauthorized();
        }

        // Percobaan ke-6 ditolak walaupun kata sandinya benar.
        $this->login()
            ->assertStatus(429)
            ->assertHeader('Retry-After', 60)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Terlalu banyak percobaan. Coba lagi dalam 60 detik.');

        $this->travel(61)->seconds();
        $this->login()->assertOk();
    }

    public function test_me_requires_valid_access_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();

        $this->postJson('/api/auth/register', $this->registerPayload());
        $token = $this->login()->json('data.access_token');

        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'budi@gmail.com');
    }

    public function test_refresh_rotates_refresh_token(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload());
        $oldRefresh = $this->login()->json('data.refresh_token');

        $response = $this->postJson('/api/auth/refresh', ['refresh_token' => $oldRefresh])
            ->assertOk()
            ->assertJsonStructure(['data' => ['access_token', 'refresh_token']]);
        $newRefresh = $response->json('data.refresh_token');
        $this->assertNotEquals($oldRefresh, $newRefresh);

        // Refresh token lama tidak bisa dipakai lagi setelah dirotasi.
        $this->postJson('/api/auth/refresh', ['refresh_token' => $oldRefresh])->assertUnauthorized();
        $this->postJson('/api/auth/refresh', ['refresh_token' => $newRefresh])->assertOk();
    }

    public function test_refresh_rejects_tampered_or_expired_token(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload());
        $refresh = $this->login()->json('data.refresh_token');

        [$id, , $random] = explode('.', $refresh, 3);
        $extended = $id.'.'.now()->addYears(5)->timestamp.'.'.$random;
        $this->postJson('/api/auth/refresh', ['refresh_token' => $extended])->assertUnauthorized();
        $this->postJson('/api/auth/refresh', ['refresh_token' => 'asal-asalan'])->assertUnauthorized();

        $this->travel(8)->days();
        $this->postJson('/api/auth/refresh', ['refresh_token' => $refresh])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi berakhir, silakan login kembali.');
    }

    public function test_logout_revokes_refresh_token(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload());
        $login = $this->login()->json('data');

        $this->withToken($login['access_token'])->postJson('/api/auth/logout')->assertOk();

        $this->assertNull(User::where('email', 'budi@gmail.com')->value('refresh_token_hash'));
        $this->postJson('/api/auth/refresh', ['refresh_token' => $login['refresh_token']])->assertUnauthorized();
    }

    public function test_seeder_runs(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseHas('ticket_categories', ['nama_kategori' => 'VIP', 'terjual' => 2]);
        $this->login('organizer@gigshub.test')->assertOk()->assertJsonPath('data.user.role', 'ORGANIZER');
    }
}
