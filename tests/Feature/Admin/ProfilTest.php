<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_update_rejects_more_than_72_bytes_and_accepts_exact_limit(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [
                'name' => $admin->name,
                'email' => $admin->email,
                'password' => str_repeat('a', 73),
            ])
            ->assertSessionHasErrors('password');

        $password = str_repeat('密', 24);

        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [
                'name' => $admin->name,
                'email' => $admin->email,
                'password' => $password,
                'password_confirmation' => $password,
                'current_password' => 'password',
            ])
            ->assertRedirect(route('admin.profil.show'));

        $this->assertTrue(password_verify($password, $admin->fresh()->password));
    }

    public function test_ganti_password_atau_email_wajib_password_saat_ini(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Alif Admin']);
        $dataDasar = ['name' => 'Alif Admin', 'email' => $admin->email];

        // Tanpa password saat ini.
        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [...$dataDasar, 'password' => 'rahasiaBaru1', 'password_confirmation' => 'rahasiaBaru1'])
            ->assertSessionHasErrors('current_password');

        // Password saat ini salah, ganti email.
        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [...$dataDasar, 'email' => 'baru@example.com', 'current_password' => 'tebakan'])
            ->assertSessionHasErrors('current_password');

        // Ulangi password tidak sama.
        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [...$dataDasar, 'password' => 'rahasiaBaru1', 'password_confirmation' => 'rahasiaBaru2', 'current_password' => 'password'])
            ->assertSessionHasErrors('password');

        $this->assertTrue(password_verify('password', $admin->fresh()->password));
        $this->assertNotSame('baru@example.com', $admin->fresh()->email);

        // Ubah nama dan no HP saja tidak perlu password saat ini.
        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [...$dataDasar, 'name' => 'Alif Taran', 'no_hp' => '081234567890'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Alif Taran', $admin->fresh()->name);
    }

    public function test_pemilik_dapat_mengganti_password_sendiri(): void
    {
        $pemilik = User::factory()->pemilik()->create(['name' => 'Pemilik Bengkel']);

        $this->actingAs($pemilik)
            ->put(route('admin.profil.update'), [
                'name' => 'Pemilik Bengkel',
                'email' => $pemilik->email,
                'password' => 'rahasiaBaru1',
                'password_confirmation' => 'rahasiaBaru1',
                'current_password' => 'password',
            ])
            ->assertRedirect(route('admin.profil.show'));

        $this->assertTrue(password_verify('rahasiaBaru1', $pemilik->fresh()->password));
    }
}
