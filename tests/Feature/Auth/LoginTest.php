<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_uses_hashed_password_and_preserves_redirect_contract(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $this->from('/login')
            ->post(route('auth.login.panel'), [
                'email' => 'admin@example.com',
                'password' => 'password',
                'remember' => '1',
            ])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->assertStringStartsNotWith('password', $admin->fresh()->password);
    }

    public function test_invalid_web_password_is_rejected_without_authentication(): void
    {
        User::factory()->admin()->create([
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $this->from('/login')
            ->post(route('auth.login.panel'), [
                'email' => 'admin@example.com',
                'password' => 'wrong-password',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_diblokir_setelah_lima_percobaan_salah(): void
    {
        $this->freezeTime();
        User::factory()->admin()->create(['email' => 'admin@example.com', 'password' => 'rahasia123']);

        foreach (range(1, 5) as $i) {
            $this->post(route('auth.login.panel'), ['email' => 'admin@example.com', 'password' => "salah{$i}"])
                ->assertSessionHasErrors('email');
        }

        // Password benar pun ditolak selama masih diblokir.
        $this->post(route('auth.login.panel'), ['email' => 'admin@example.com', 'password' => 'rahasia123'])
            ->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan login. Coba lagi dalam 60 detik.']);
        $this->assertGuest();

        $this->travel(61)->seconds();

        $this->post(route('auth.login.panel'), ['email' => 'admin@example.com', 'password' => 'rahasia123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_bcrypt_login_works_with_argon2id_default_hash_driver(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'bcrypt-admin@example.com',
            'password' => 'bcrypt-password',
        ]);
        $defaultDriver = config('hashing.driver');

        try {
            config(['hashing.driver' => 'argon2id']);

            $this->postJson('/api/v1/auth/login', [
                'email' => 'bcrypt-admin@example.com',
                'password' => 'bcrypt-password',
            ])->assertOk()
                ->assertJsonPath('data.role', User::ROLE_ADMIN);

            $this->post(route('auth.login.panel'), [
                'email' => 'bcrypt-admin@example.com',
                'password' => 'bcrypt-password',
            ])->assertRedirect(route('admin.dashboard'));

            $this->assertAuthenticatedAs($admin);
        } finally {
            config(['hashing.driver' => $defaultDriver]);
        }
    }

    public function test_legacy_password_backfill_hashes_plaintext_once_and_preserves_existing_bcrypt(): void
    {
        $legacyPassword = 'legacy-plaintext-password';
        $legacyId = DB::table('tb_user')->insertGetId([
            'name' => 'Legacy Admin',
            'email' => 'legacy-admin@example.com',
            'password' => $legacyPassword,
            'role' => User::ROLE_ADMIN,
        ], 'id_user');
        $existingPassword = 'existing-bcrypt-password';
        $existingHash = Hash::make($existingPassword);
        $hashedId = DB::table('tb_user')->insertGetId([
            'name' => 'Hashed Admin',
            'email' => 'hashed-admin@example.com',
            'password' => $existingHash,
            'role' => User::ROLE_ADMIN,
        ], 'id_user');
        $longPassword = str_repeat('legacy-long-password-', 5);
        $longId = DB::table('tb_user')->insertGetId([
            'name' => 'Legacy Long Admin',
            'email' => 'legacy-long-admin@example.com',
            'password' => $longPassword,
            'role' => User::ROLE_ADMIN,
        ], 'id_user');

        $this->assertGreaterThan(72, strlen($longPassword));

        $migration = require database_path('migrations/2026_09_22_000001_hash_existing_user_passwords.php');
        $migration->up();

        $longHash = DB::table('tb_user')->where('id_user', $longId)->value('password');
        $expectedAlgorithm = in_array('argon2id', password_algos(), true) ? 'argon2id' : 'argon2i';
        $this->assertSame($expectedAlgorithm, password_get_info($longHash)['algoName']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'legacy-long-admin@example.com',
            'password' => $longPassword,
        ])->assertOk()
            ->assertJsonPath('data.role', User::ROLE_ADMIN);

        $this->post(route('auth.login.panel'), [
            'email' => 'legacy-long-admin@example.com',
            'password' => $longPassword,
        ])->assertRedirect(route('admin.dashboard'));

        $migration->up();
        $longHashAfterSecondRun = DB::table('tb_user')->where('id_user', $longId)->value('password');
        $this->assertSame($longHash, $longHashAfterSecondRun);

        $migratedPassword = DB::table('tb_user')->where('id_user', $legacyId)->value('password');
        $this->assertNotSame($legacyPassword, $migratedPassword);
        $this->assertTrue(Hash::check($legacyPassword, $migratedPassword));

        $preservedHash = DB::table('tb_user')->where('id_user', $hashedId)->value('password');
        $this->assertSame($existingHash, $preservedHash);
        $this->assertTrue(Hash::check($existingPassword, $preservedHash));

        $migration->up();

        $this->assertSame(
            $migratedPassword,
            DB::table('tb_user')->where('id_user', $legacyId)->value('password'),
        );
        $this->assertSame(
            $existingHash,
            DB::table('tb_user')->where('id_user', $hashedId)->value('password'),
        );
    }
}
