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
            ])
            ->assertRedirect(route('admin.profil.show'));

        $this->assertTrue(password_verify($password, $admin->fresh()->password));
    }
}
