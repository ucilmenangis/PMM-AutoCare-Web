<?php

namespace Tests\Feature\Deadline;

use App\Models\Pesanan;
use App\Support\WaktuBisnis;

/**
 * Filter "Lewat Deadline" di panel admin web (PRD fitur deadline § 4.4).
 *
 * Definisi filter harus identik dengan endpoint API
 * `GET /api/v1/admin/pesanan/overdue` (PRD § 7.5): pesanan non-terminal
 * yang target selesainya sudah terlewat.
 */
class FilterOverdueAdminTest extends DeadlineTestCase
{
    private function siapkanOverdue(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan(now()->subHours(3));
        $this->beriDeadline(120, 30);
        $this->pesanan->fresh()->update(['target_selesai_at' => now()->subMinutes(30)]);
    }

    public function test_filter_overdue_menampilkan_pesanan_terlambat(): void
    {
        $this->siapkanOverdue();

        $this->actingAs($this->admin)
            ->get('/admin/pesanan?overdue=1')
            ->assertOk()
            ->assertSee($this->pesanan->kode_pesanan)
            ->assertSee('Terlambat');
    }

    public function test_filter_overdue_menyembunyikan_pesanan_normal(): void
    {
        // Pesanan aktif tapi deadline-nya masih jauh.
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();
        $this->beriDeadline(120, 30);

        $this->actingAs($this->admin)
            ->get('/admin/pesanan?overdue=1')
            ->assertOk()
            ->assertDontSee($this->pesanan->kode_pesanan);
    }

    public function test_pesanan_terminal_tidak_muncul_walau_terlambat(): void
    {
        $this->siapkanOverdue();
        $this->pesanan->fresh()->update(['status' => Pesanan::STATUS_SELESAI]);

        $this->actingAs($this->admin)
            ->get('/admin/pesanan?overdue=1')
            ->assertOk()
            ->assertDontSee($this->pesanan->kode_pesanan);
    }

    /**
     * Daftar tanpa filter tetap memuat semua pesanan, termasuk yang terlambat.
     */
    public function test_daftar_biasa_tetap_memuat_pesanan_terlambat(): void
    {
        $this->siapkanOverdue();

        $this->actingAs($this->admin)
            ->get('/admin/pesanan')
            ->assertOk()
            ->assertSee($this->pesanan->kode_pesanan);
    }

    /**
     * Kolom Target Selesai tampil di tabel daftar.
     */
    public function test_tabel_memuat_kolom_target_selesai(): void
    {
        $this->beriDeadline(120, 30);

        $this->actingAs($this->admin)
            ->get('/admin/pesanan')
            ->assertOk()
            ->assertSeeText('Target Selesai')
            // View menampilkan target dalam WIB (WaktuBisnis::tampil), bukan
            // UTC mentah — bandingkan dengan bentuk yang sama.
            ->assertSee(
                WaktuBisnis::tampil($this->pesanan->fresh()->target_selesai_at)
                    ->translatedFormat('d M Y, H:i'),
            );
    }

    /**
     * Kartu ringkasan dashboard memuat angka pesanan lewat deadline.
     */
    public function test_dashboard_memuat_kartu_lewat_deadline(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSeeText('Lewat Deadline');

        $this->siapkanOverdue();

        $this->actingAs($this->admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSeeText('Lewat Deadline')
            ->assertSeeText('Perlu penjadwalan ulang');
    }

    /**
     * Admin wajib login — tamu diarahkan ke halaman login.
     */
    public function test_tamu_tidak_bisa_melihat_filter(): void
    {
        $this->get('/admin/pesanan?overdue=1')->assertRedirect('/login');
    }
}
