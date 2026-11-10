<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_pelanggan_dapat_mendaftar_dan_menerima_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'nama' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'no_hp' => '081234567890',
            'alamat' => 'Jl. Melati No. 12',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Registrasi berhasil')
            ->assertJsonPath('data.pelanggan.nama', 'Budi Santoso')
            ->assertJsonPath('data.pelanggan.email', 'budi@example.com')
            ->assertJsonStructure(['data' => ['token', 'pelanggan' => ['id', 'nama', 'email', 'no_hp', 'alamat']]]);

        // Satu akun tb_user (role pelanggan) + satu tb_pelanggan.
        $this->assertDatabaseHas('tb_user', [
            'email' => 'budi@example.com',
            'role' => User::ROLE_PELANGGAN,
        ]);
        $storedPassword = User::where('email', 'budi@example.com')->value('password');
        $this->assertNotSame('rahasia123', $storedPassword);
        $this->assertTrue(Hash::check('rahasia123', $storedPassword));
        $this->assertDatabaseCount('tb_pelanggan', 1);
    }

    public function test_registration_limits_password_to_72_bytes_including_multibyte_characters(): void
    {
        foreach ([
            ['email' => 'password-73-bytes@example.com', 'password' => str_repeat('a', 73)],
            ['email' => 'password-75-multibytes@example.com', 'password' => str_repeat('密', 25)],
        ] as $case) {
            $this->postJson('/api/v1/auth/register', [
                'nama' => 'Budi Santoso',
                'email' => $case['email'],
                'password' => $case['password'],
                'no_hp' => '081234567890',
            ])->assertUnprocessable()
                ->assertJsonPath('success', false)
                ->assertJsonPath('data.errors.password.0', 'Kolom password tidak boleh lebih dari 72 byte.');
        }

        $this->postJson('/api/v1/auth/register', [
            'nama' => 'Budi Santoso',
            'email' => 'batas@example.com',
            'password' => str_repeat('密', 24),
            'no_hp' => '081234567890',
        ])->assertCreated();
    }

    public function test_email_yang_sudah_terdaftar_ditolak(): void
    {
        User::factory()->create(['email' => 'budi@example.com']);

        $response = $this->postJson('/api/v1/auth/register', [
            'nama' => 'Budi Lain',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'no_hp' => '081234567890',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.kode', 'UNPROCESSABLE_CONTENT');

        // data.errors berupa OBJEK {field: [pesan]}, bukan array.
        $this->assertIsArray($response->json('data.errors'));
        $this->assertArrayHasKey('email', $response->json('data.errors'));
    }

    public function test_pelanggan_dapat_login(): void
    {
        $user = User::factory()->pelanggan()->create([
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Login berhasil')
            ->assertJsonStructure(['data' => ['token', 'pelanggan' => ['id', 'nama', 'email']]]);
    }

    public function test_login_dengan_password_salah_ditolak(): void
    {
        User::factory()->pelanggan()->create([
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'password-salah',
        ])->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Email atau password salah')
            ->assertJsonPath('data.kode', 'UNAUTHENTICATED');
    }

    /**
     * Admin & pemilik boleh memperoleh token agar dapat memakai endpoint API
     * operasional (PRD § 7.3). Respons menyertakan `role`, dan `pelanggan`
     * bernilai null karena keduanya tidak punya profil pelanggan.
     */
    public function test_admin_dapat_login_lewat_api(): void
    {
        User::factory()->admin()->create([
            'email' => 'admin@pmm-auto.test',
            'password' => 'rahasia123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@pmm-auto.test',
            'password' => 'rahasia123',
        ])->assertOk()
            ->assertJsonPath('message', 'Login berhasil')
            ->assertJsonPath('data.role', User::ROLE_ADMIN)
            ->assertJsonPath('data.pelanggan', null)
            ->assertJsonStructure(['data' => ['token', 'role', 'pelanggan']]);
    }

    public function test_pemilik_dapat_login_lewat_api(): void
    {
        User::factory()->pemilik()->create([
            'email' => 'pemilik@pmm-auto.test',
            'password' => 'rahasia123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'pemilik@pmm-auto.test',
            'password' => 'rahasia123',
        ])->assertOk()
            ->assertJsonPath('data.role', User::ROLE_PEMILIK)
            ->assertJsonPath('data.pelanggan', null);
    }

    /**
     * Registrasi publik tetap hanya untuk pelanggan (PRD § 8.3) —
     * tidak ada pendaftaran mandiri untuk admin/pemilik.
     */
    public function test_registrasi_selalu_menghasilkan_role_pelanggan(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'nama' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'no_hp' => '081234567890',
        ])->assertCreated();

        $this->assertDatabaseHas('tb_user', [
            'email' => 'budi@example.com',
            'role' => User::ROLE_PELANGGAN,
        ]);
    }

    public function test_pelanggan_dapat_logout_dan_token_dicabut(): void
    {
        $user = User::factory()->pelanggan()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logout berhasil');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_endpoint_terlindungi_menolak_tanpa_token(): void
    {
        $this->getJson('/api/v1/profil')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.kode', 'UNAUTHENTICATED');
    }

    /** Token aplikasi berlaku 30 hari; setelah itu pelanggan diminta masuk lagi. */
    public function test_token_kedaluwarsa_setelah_30_hari(): void
    {
        $user = User::factory()->pelanggan()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->travel(29)->days();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/profil')->assertOk();

        $this->travel(2)->days();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/profil')
            ->assertStatus(401)
            ->assertJsonPath('data.kode', 'UNAUTHENTICATED');
    }

    public function test_seeded_demo_password_remains_valid_after_hashing(): void
    {
        $this->seed(UserSeeder::class);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@pmm-auto.test',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.user.role', User::ROLE_ADMIN);

        $this->assertNotSame(
            'password',
            User::where('email', 'admin@pmm-auto.test')->value('password'),
        );
    }
}
