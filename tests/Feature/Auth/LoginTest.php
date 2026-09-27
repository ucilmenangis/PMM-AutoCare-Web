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

        $migration = require database_path('migrations/2026_09_22_000001_hash_existing_user_passwords.php');
        $migration->up();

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
