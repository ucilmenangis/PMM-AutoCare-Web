<?php

namespace Tests\Feature\Deadline;

use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Services\DeadlineService;

/**
 * Timeline riwayat diperluas dengan peristiwa deadline
 * (PRD fitur deadline § 7.2).
 *
 * Satu timeline memuat perubahan status biasa DAN peristiwa deadline;
 * mobile membedakannya lewat `jenis_peristiwa`.
 */
class RiwayatStatusTimelineTest extends DeadlineTestCase
{
    private function riwayatPelanggan(): array
    {
        return $this->withHeaders($this->sebagai('pelanggan'))
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}/riwayat-status")
            ->assertOk()
            ->json('data.riwayat');
    }

    public function test_perubahan_status_biasa_memiliki_jenis_peristiwa(): void
    {
        RiwayatStatus::create([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'status' => 'diterima',
            'waktu' => now(),
        ]);

        $riwayat = $this->riwayatPelanggan();

        $this->assertSame(
            RiwayatStatus::PERISTIWA_STATUS,
            $riwayat[0]['jenis_peristiwa'],
            'Riwayat tanpa jenis_peristiwa eksplisit memakai nilai bawaan status_changed.',
        );
    }

    public function test_peristiwa_deadline_set_muncul_di_timeline(): void
    {
        $this->beriDeadline(120, 30);

        $riwayat = $this->riwayatPelanggan();

        $peristiwa = array_column($riwayat, 'jenis_peristiwa');
        $this->assertContains(RiwayatStatus::PERISTIWA_DEADLINE_SET, $peristiwa);
    }

    public function test_metadata_deadline_memuat_versi_dan_target(): void
    {
        $this->beriDeadline(120, 30);

        $riwayat = $this->riwayatPelanggan();

        $baris = collect($riwayat)
            ->firstWhere('jenis_peristiwa', RiwayatStatus::PERISTIWA_DEADLINE_SET);

        $this->assertNotNull($baris, 'Baris peristiwa deadline_set harus ada.');
        $this->assertArrayHasKey('metadata', $baris);
        $this->assertSame(1, $baris['metadata']['deadline_version']);
        $this->assertSame(30, $baris['metadata']['red_threshold_minutes']);
        $this->assertSame('admin', $baris['metadata']['sumber']);
        $this->assertStringEndsWith('Z', $baris['metadata']['target_baru']);
    }

    public function test_peristiwa_reschedule_memuat_target_lama_dan_alasan(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('admin'))
            ->postJson("/api/v1/admin/pesanan/{$this->pesanan->id_pesanan}/reschedule", [
                'target_selesai_at' => now()->addHours(6)->toIso8601String(),
                'alasan' => 'Antrean mekanik padat.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk();

        $riwayat = $this->riwayatPelanggan();

        $baris = collect($riwayat)
            ->firstWhere('jenis_peristiwa', RiwayatStatus::PERISTIWA_DEADLINE_RESCHEDULED);

        $this->assertNotNull($baris);
        $this->assertSame(2, $baris['metadata']['deadline_version']);
        $this->assertSame('Antrean mekanik padat.', $baris['metadata']['alasan']);
        $this->assertNotNull($baris['metadata']['target_lama']);
        $this->assertNotNull($baris['metadata']['target_baru']);
    }

    public function test_riwayat_tanpa_metadata_tidak_mengirim_field_kosong(): void
    {
        RiwayatStatus::create([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'status' => 'diterima',
            'waktu' => now(),
        ]);

        $riwayat = $this->riwayatPelanggan();

        $this->assertArrayNotHasKey(
            'metadata',
            $riwayat[0],
            'Field metadata tidak dikirim bila kosong, agar app lama tetap kompatibel.',
        );
    }

    public function test_timeline_terurut_menaik_dan_memuat_kedua_jenis_peristiwa(): void
    {
        // Perubahan status biasa.
        RiwayatStatus::create([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'status' => 'diterima',
            'waktu' => now()->subMinutes(10),
        ]);

        // Peristiwa deadline.
        $this->beriDeadline(120, 30);

        $riwayat = $this->riwayatPelanggan();

        $peristiwa = array_column($riwayat, 'jenis_peristiwa');
        $this->assertContains(RiwayatStatus::PERISTIWA_STATUS, $peristiwa);
        $this->assertContains(RiwayatStatus::PERISTIWA_DEADLINE_SET, $peristiwa);

        // Terurut menaik berdasarkan waktu.
        $waktu = array_column($riwayat, 'waktu');
        $terurut = $waktu;
        sort($terurut);
        $this->assertSame($terurut, $waktu, 'Timeline harus urut menaik per waktu.');
    }

    public function test_peristiwa_overdue_tercatat_dengan_jenis_khusus(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan(now()->subHours(3));
        $this->beriDeadline(120, 30);
        $this->pesanan->fresh()->update(['target_selesai_at' => now()->subMinutes(10)]);

        app(DeadlineService::class)->deteksiOverrun($this->pesanan->fresh());

        $riwayat = $this->riwayatPelanggan();

        $baris = collect($riwayat)
            ->firstWhere('jenis_peristiwa', RiwayatStatus::PERISTIWA_DEADLINE_OVERDUE);

        $this->assertNotNull($baris);
        $this->assertSame('system', $baris['metadata']['sumber']);
    }
}
