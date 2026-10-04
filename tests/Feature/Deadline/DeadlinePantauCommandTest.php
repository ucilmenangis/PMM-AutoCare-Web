<?php

namespace Tests\Feature\Deadline;

use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Services\DeadlineService;
use Illuminate\Support\Facades\Artisan;

/**
 * Command scheduler `deadline:pantau` (PRD fitur deadline § 6.3).
 *
 * Invarian: scheduler adalah materialisasi, bukan sumber kebenaran —
 * dijalankan berulang kali pun tidak boleh menggandakan notifikasi/riwayat.
 */
class DeadlinePantauCommandTest extends DeadlineTestCase
{
    /**
     * Siapkan pesanan aktif yang deadline-nya sudah lewat 30 menit.
     */
    private function siapkanOverdue(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan(now()->subHours(3));
        $this->beriDeadline(120, 30);
        $this->pesanan->fresh()->update(['target_selesai_at' => now()->subMinutes(30)]);
    }

    /**
     * Siapkan pesanan aktif yang memasuki ambang merah (sisa 10 menit).
     */
    private function siapkanWarning(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan(now()->subHour());
        $this->beriDeadline(120, 30);
        $this->pesanan->fresh()->update(['target_selesai_at' => now()->addMinutes(10)]);
    }

    public function test_command_membuat_notifikasi_dan_riwayat_overdue(): void
    {
        $this->siapkanOverdue();

        Artisan::call('deadline:pantau');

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
     * PRD § 6.3: scheduler idempoten walau dijalankan berulang.
     */
    public function test_command_dijalankan_dua_kali_tidak_menggandakan(): void
    {
        $this->siapkanOverdue();

        Artisan::call('deadline:pantau');
        Artisan::call('deadline:pantau');

        $this->assertSame(1, Notifikasi::where('id_pesanan', $this->pesanan->id_pesanan)
            ->where('jenis', Notifikasi::JENIS_OVERDUE)
            ->count());
    }

    public function test_command_membuat_notifikasi_warning_saat_memasuki_ambang(): void
    {
        $this->siapkanWarning();

        Artisan::call('deadline:pantau');

        $this->assertDatabaseHas('tb_notifikasi', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis' => Notifikasi::JENIS_WARNING,
        ]);
    }

    public function test_command_tidak_menyentuh_pesanan_terminal(): void
    {
        $this->siapkanOverdue();
        $this->pesanan->fresh()->update(['status' => Pesanan::STATUS_DIBATALKAN]);

        Artisan::call('deadline:pantau');

        $this->assertSame(0, Notifikasi::where('id_pesanan', $this->pesanan->id_pesanan)->count());
    }

    public function test_command_tidak_menyentuh_pesanan_tanpa_deadline(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();

        Artisan::call('deadline:pantau');

        $this->assertSame(0, Notifikasi::count());
    }

    /**
     * PRD § 15.4: dry-run hanya melaporkan, tidak menulis.
     */
    public function test_dry_run_tidak_menulis_apapun(): void
    {
        $this->siapkanOverdue();

        $keluaran = Artisan::call('deadline:pantau', ['--dry-run' => true]);

        $this->assertSame(0, $keluaran);
        $this->assertSame(0, Notifikasi::count());
        $this->assertDatabaseMissing('tb_riwayat_status', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis_peristiwa' => 'deadline_overdue',
        ]);
    }

    public function test_dry_run_melaporkan_kandidat_overdue(): void
    {
        $this->siapkanOverdue();

        Artisan::call('deadline:pantau', ['--dry-run' => true]);
        $keluaran = Artisan::output();

        $this->assertStringContainsString('1', $keluaran);
        $this->assertStringContainsString('dry-run', $keluaran);
    }

    /**
     * Pesanan yang deadline-nya lewat lebih dari jendela pantau tidak
     * dipindai — pembukuan retroaktif tidak diinginkan (lihat konstanta
     * JENDELA_HARI pada command).
     */
    public function test_pesanan_lewat_jendela_pantau_tidak_dibukukan(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan(now()->subDays(10));
        $this->beriDeadline(120, 30);
        $this->pesanan->fresh()->update(['target_selesai_at' => now()->subDays(8)]);

        Artisan::call('deadline:pantau');

        $this->assertSame(0, Notifikasi::count());
    }

    /**
     * PRD § 6.3: versi baru boleh dibukukan ulang oleh scheduler.
     */
    public function test_versi_baru_setelah_reschedule_dibukakan_lagi(): void
    {
        $this->siapkanOverdue();
        Artisan::call('deadline:pantau');

        // Reschedule ke masa depan → versi 2, lalu lewatkan lagi.
        app(DeadlineService::class)->reschedule(
            $this->pesanan->fresh(),
            now()->addHours(4),
            30,
            'Menunggu sparepart.',
            1,
            $this->admin->id_user,
        );
        $this->pesanan->fresh()->update(['target_selesai_at' => now()->subMinutes(5)]);

        Artisan::call('deadline:pantau');

        $this->assertSame(
            2,
            Notifikasi::where('id_pesanan', $this->pesanan->id_pesanan)
                ->where('jenis', Notifikasi::JENIS_OVERDUE)
                ->count(),
        );
    }
}
