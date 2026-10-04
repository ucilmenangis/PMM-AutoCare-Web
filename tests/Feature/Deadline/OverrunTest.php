<?php

namespace Tests\Feature\Deadline;

use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Services\DeadlineService;

/**
 * Overrun & notifikasi (PRD fitur deadline § 4.3, § 4.4, § 6.3, § 7.5).
 *
 * Fokus: deteksi overrun TIDAK mengubah status bisnis, dan notifikasi
 * idempoten lewat `dedupe_key` walau scheduler berjalan berulang.
 */
class OverrunTest extends DeadlineTestCase
{
    private DeadlineService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(DeadlineService::class);
    }

    /**
     * Siapkan pesanan yang sedang dikerjakan dengan deadline sudah lewat.
     */
    private function siapkanOverdue(int $menitLewat = 30): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan(now()->subHours(3));
        $this->beriDeadline(120, 30);

        // Geser deadline ke masa lalu.
        $this->pesanan->fresh()->update([
            'target_selesai_at' => now()->subMinutes($menitLewat),
        ]);
    }

    public function test_overrun_tidak_mengubah_status_pesanan(): void
    {
        $this->siapkanOverdue();

        $this->service->deteksiOverrun($this->pesanan->fresh());

        // PRD § 4.4: overrun adalah kondisi turunan, bukan status baru.
        $this->assertSame(Pesanan::STATUS_DIKERJAKAN, $this->pesanan->fresh()->status);
    }

    public function test_overrun_membuat_notifikasi_dan_riwayat(): void
    {
        $this->siapkanOverdue();

        $dicatat = $this->service->deteksiOverrun($this->pesanan->fresh());

        $this->assertContains(Notifikasi::JENIS_OVERDUE, $dicatat);
        $this->assertDatabaseHas('tb_notifikasi', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis' => Notifikasi::JENIS_OVERDUE,
        ]);
        $this->assertDatabaseHas('tb_riwayat_status', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis_peristiwa' => 'deadline_overdue',
        ]);
    }

    /**
     * PRD § 4.3: maksimal satu notifikasi per (pesanan, versi, jenis).
     */
    public function test_notifikasi_overdue_idempoten_walau_dijalankan_berulang(): void
    {
        $this->siapkanOverdue();

        $pertama = $this->service->deteksiOverrun($this->pesanan->fresh());
        $kedua = $this->service->deteksiOverrun($this->pesanan->fresh());
        $ketiga = $this->service->deteksiOverrun($this->pesanan->fresh());

        $this->assertContains(Notifikasi::JENIS_OVERDUE, $pertama);
        $this->assertEmpty($kedua, 'Panggilan kedua tidak boleh membuat notifikasi baru.');
        $this->assertEmpty($ketiga);

        $this->assertSame(
            1,
            Notifikasi::where('id_pesanan', $this->pesanan->id_pesanan)
                ->where('jenis', Notifikasi::JENIS_OVERDUE)
                ->count(),
        );
    }

    public function test_notifikasi_warning_dibuat_saat_memasuki_ambang(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan(now()->subHours(1));
        $this->beriDeadline(120, 30);

        // Sisa 10 menit, ambang 30 → warning.
        $this->pesanan->fresh()->update([
            'target_selesai_at' => now()->addMinutes(10),
        ]);

        $dicatat = $this->service->deteksiOverrun($this->pesanan->fresh());

        $this->assertContains(Notifikasi::JENIS_WARNING, $dicatat);
        $this->assertDatabaseHas('tb_notifikasi', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis' => Notifikasi::JENIS_WARNING,
        ]);
    }

    public function test_notifikasi_warning_juga_idempoten(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan(now()->subHours(1));
        $this->beriDeadline(120, 30);
        $this->pesanan->fresh()->update(['target_selesai_at' => now()->addMinutes(10)]);

        $this->service->deteksiOverrun($this->pesanan->fresh());
        $kedua = $this->service->deteksiOverrun($this->pesanan->fresh());

        $this->assertEmpty($kedua);
        $this->assertSame(
            1,
            Notifikasi::where('id_pesanan', $this->pesanan->id_pesanan)
                ->where('jenis', Notifikasi::JENIS_WARNING)
                ->count(),
        );
    }

    /**
     * PRD § 4.3: versi baru boleh menghasilkan warning/overdue baru.
     */
    public function test_reschedule_versi_baru_boleh_membuat_notifikasi_baru(): void
    {
        $this->siapkanOverdue();
        $this->service->deteksiOverrun($this->pesanan->fresh());

        // Reschedule ke masa depan → versi 2.
        $this->service->reschedule(
            $this->pesanan->fresh(),
            now()->addHours(4),
            30,
            'Menunggu sparepart.',
            1,
            $this->admin->id_user,
        );

        // Lewatkan deadline versi 2.
        $this->pesanan->fresh()->update(['target_selesai_at' => now()->subMinutes(5)]);

        $dicatat = $this->service->deteksiOverrun($this->pesanan->fresh());

        $this->assertContains(Notifikasi::JENIS_OVERDUE, $dicatat);
        $this->assertSame(
            2,
            Notifikasi::where('id_pesanan', $this->pesanan->id_pesanan)
                ->where('jenis', Notifikasi::JENIS_OVERDUE)
                ->count(),
            'Versi baru boleh menghasilkan notifikasi overdue tersendiri.',
        );
    }

    public function test_pesanan_selesai_tidak_memicu_overrun(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();
        $this->beriDeadline(60, 30);
        $this->pesanan->fresh()->update([
            'target_selesai_at' => now()->subHour(),
            'status' => Pesanan::STATUS_SELESAI,
        ]);

        $dicatat = $this->service->deteksiOverrun($this->pesanan->fresh());

        $this->assertEmpty($dicatat);
    }

    public function test_pesanan_dibatalkan_tidak_memicu_overrun(): void
    {
        $this->siapkanOverdue();
        $this->pesanan->fresh()->update(['status' => Pesanan::STATUS_DIBATALKAN]);

        $dicatat = $this->service->deteksiOverrun($this->pesanan->fresh());

        $this->assertEmpty($dicatat);
    }

    // =================================================================
    // Daftar overdue (PRD § 7.5)
    // =================================================================

    public function test_daftar_overdue_menampilkan_pesanan_terlambat(): void
    {
        $this->siapkanOverdue();

        $response = $this->withHeaders($this->sebagai('admin'))
            ->getJson('/api/v1/admin/pesanan/overdue');

        $response->assertOk()
            ->assertJsonPath('message', 'Daftar pesanan melewati deadline')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id_pesanan', $this->pesanan->id_pesanan)
            ->assertJsonPath('data.0.remaining_seconds', 0)
            ->assertJsonStructure(['data' => [[
                'id_pesanan', 'kode_pesanan', 'status', 'pelanggan',
                'mekanik', 'target_selesai_at', 'remaining_seconds', 'deadline_version',
            ]], 'meta']);
    }

    public function test_daftar_overdue_tidak_memuat_pesanan_terminal(): void
    {
        $this->siapkanOverdue();
        $this->pesanan->fresh()->update(['status' => Pesanan::STATUS_SELESAI]);

        $this->withHeaders($this->sebagai('admin'))
            ->getJson('/api/v1/admin/pesanan/overdue')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_daftar_overdue_tidak_memuat_pesanan_tanpa_deadline(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();

        $this->withHeaders($this->sebagai('admin'))
            ->getJson('/api/v1/admin/pesanan/overdue')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_daftar_overdue_tidak_memuat_pesanan_yang_belum_terlambat(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();
        $this->beriDeadline(120, 30);   // masih jauh

        $this->withHeaders($this->sebagai('admin'))
            ->getJson('/api/v1/admin/pesanan/overdue')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_pelanggan_tidak_boleh_melihat_daftar_overdue(): void
    {
        $this->withHeaders($this->sebagai('pelanggan'))
            ->getJson('/api/v1/admin/pesanan/overdue')
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');
    }

    public function test_pemilik_dapat_melihat_daftar_overdue(): void
    {
        $this->siapkanOverdue();

        $this->withHeaders($this->sebagai('pemilik'))
            ->getJson('/api/v1/admin/pesanan/overdue')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    /**
     * PRD § 7.5: overdue wajib dipaginasi.
     */
    public function test_daftar_overdue_memakai_paginasi(): void
    {
        $this->siapkanOverdue();

        $this->withHeaders($this->sebagai('admin'))
            ->getJson('/api/v1/admin/pesanan/overdue?per_page=5')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonStructure(['meta' => ['total', 'per_page', 'current_page', 'last_page']]);
    }
}
