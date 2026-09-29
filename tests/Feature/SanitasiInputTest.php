<?php

namespace Tests\Feature;

use App\Models\Mobil;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SanitasiInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_profil_admin_menolak_no_hp_berisi_huruf(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Alif Admin']);

        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [
                'name' => 'Alif Admin',
                'email' => $admin->email,
                'no_hp' => '08abc123456',
            ])
            ->assertSessionHasErrors('no_hp');

        $this->actingAs($admin)
            ->put(route('admin.profil.update'), [
                'name' => 'Alif Admin',
                'email' => $admin->email,
                'no_hp' => '0812 3456 7890',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('081234567890', $admin->fresh()->no_hp);
    }

    public function test_registrasi_menolak_no_hp_dan_nama_tidak_wajar(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'nama' => 'Budi <script>',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'no_hp' => 'nomor saya',
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['nama', 'no_hp']]]);
    }

    public function test_plat_diseragamkan_dan_format_salah_ditolak(): void
    {
        $user = User::factory()->pelanggan()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'n1234ab', 'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018])
            ->assertCreated();

        $this->assertSame('N 1234 AB', Mobil::sole()->plat_nomor);

        // Plat yang sama dengan penulisan berbeda tetap dianggap duplikat.
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'N  1234 ab', 'merk' => 'Honda', 'tipe' => 'Jazz', 'tahun' => 2019])
            ->assertStatus(422);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/mobil', ['plat_nomor' => 'PLAT ASAL', 'merk' => 'Honda', 'tipe' => 'Jazz', 'tahun' => 2019])
            ->assertStatus(422);

        $this->assertSame(1, Mobil::count());
    }
}
