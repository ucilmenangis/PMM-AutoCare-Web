<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi production: jaring terakhir tidak boleh mengubah validasi web menjadi 500.
 */
class WebAjaxErrorTest extends TestCase
{
    use RefreshDatabase;

    public function test_validasi_web_ajax_tetap_422_saat_debug_mati(): void
    {
        config(['app.debug' => false]);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.layanan.store'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('nama_layanan')
            ->assertJsonMissingPath('data.kode');
    }
}
