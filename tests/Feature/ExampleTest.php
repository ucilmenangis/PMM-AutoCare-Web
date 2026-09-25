<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Halaman root mengarahkan ke panel admin.
     *
     * Sejak panel admin dibangun, '/' bukan lagi halaman statis — ia
     * me-redirect ke dashboard, yang kemudian meminta login bila belum ada
     * sesi. Karena itu yang diuji di sini adalah redirect-nya, bukan 200.
     */
    public function test_root_mengarahkan_ke_panel_admin(): void
    {
        $this->get('/')->assertRedirect(route('admin.dashboard'));
    }
}
