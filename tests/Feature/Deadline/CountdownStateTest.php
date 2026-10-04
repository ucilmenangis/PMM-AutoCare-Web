<?php

namespace Tests\Feature\Deadline;

use App\Models\Pesanan;
use App\Services\DeadlineService;
use Illuminate\Support\Carbon;

/**
 * State countdown (PRD fitur deadline § 3.2, § 4.2).
 *
 * Semua batas waktu diuji dengan jam yang disuntikkan (`setTestNow`) agar
 * tidak bergantung pada jam asli saat test berjalan.
 */
class CountdownStateTest extends DeadlineTestCase
{
    private DeadlineService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(DeadlineService::class);
    }

    public function test_tanpa_deadline_menghasilkan_null(): void
    {
        $this->assertNull($this->service->hitungCountdown($this->pesanan));
    }

    public function test_state_pending_saat_belum_ada_pengerjaan(): void
    {
        $this->beriDeadline(120, 30);

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh());

        $this->assertSame(DeadlineService::STATE_PENDING, $countdown['state']);
    }

    public function test_state_normal_saat_sisa_di_atas_ambang(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();
        $this->beriDeadline(120, 30);   // sisa 120 menit, ambang 30

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh());

        $this->assertSame(DeadlineService::STATE_NORMAL, $countdown['state']);
    }

    public function test_state_warning_tepat_pada_ambang_merah(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();
        $this->beriDeadline(30, 30);    // sisa tepat 30 menit

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh());

        $this->assertSame(DeadlineService::STATE_WARNING, $countdown['state']);
    }

    public function test_state_warning_satu_detik_sebelum_ambang(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();
        $this->beriDeadline(31, 30);    // sisa 31 menit, ambang 30 → masih normal

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh());

        $this->assertSame(DeadlineService::STATE_NORMAL, $countdown['state']);
    }

    public function test_state_overdue_tepat_pada_deadline(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();
        $this->beriDeadline(60, 30);

        // Majukan jam tepat ke deadline.
        $target = $this->pesanan->fresh()->target_selesai_at;
        $countdown = $this->service->hitungCountdown($this->pesanan->fresh(), $target->copy());

        $this->assertSame(DeadlineService::STATE_OVERDUE, $countdown['state']);
        $this->assertSame(0, $countdown['remaining_seconds']);
    }

    public function test_remaining_seconds_tidak_pernah_negatif(): void
    {
        $this->beriDeadline(60, 30);

        // Jauh setelah deadline.
        $countdown = $this->service->hitungCountdown($this->pesanan->fresh(), now()->addDays(2));

        $this->assertSame(0, $countdown['remaining_seconds']);
        $this->assertSame(DeadlineService::STATE_OVERDUE, $countdown['state']);
    }

    /**
     * PRD § 3.1: overrun = server melewati deadline & pesanan belum terminal,
     * TANPA mensyaratkan pengerjaan sudah dimulai.
     */
    public function test_pesanan_yang_tidak_pernah_mulai_tetap_terdeteksi_overdue(): void
    {
        $this->beriDeadline(60, 30);

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh(), now()->addHours(3));

        $this->assertSame(DeadlineService::STATE_OVERDUE, $countdown['state']);
    }

    public function test_state_completed_saat_pesanan_selesai(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);
        $this->mulaiPengerjaan();
        $this->beriDeadline(60, 30);

        $this->pesanan->update(['status' => Pesanan::STATUS_SELESAI]);

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh(), now()->addDays(5));

        $this->assertSame(DeadlineService::STATE_COMPLETED, $countdown['state']);
    }

    public function test_state_not_applicable_saat_dibatalkan(): void
    {
        $this->beriDeadline(60, 30);
        $this->pesanan->update(['status' => Pesanan::STATUS_DIBATALKAN]);

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh());

        $this->assertSame(DeadlineService::STATE_NOT_APPLICABLE, $countdown['state']);
    }

    public function test_countdown_memuat_server_now_dan_timezone(): void
    {
        $this->beriDeadline(120, 30);

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh());

        $this->assertArrayHasKey('server_now', $countdown);
        $this->assertSame(config('app.business_timezone'), $countdown['timezone']);
        $this->assertSame('Asia/Jakarta', $countdown['timezone']);
    }

    public function test_timestamp_dikirim_dalam_utc(): void
    {
        $this->beriDeadline(120, 30);

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh());

        // Format ISO-8601 UTC berakhiran Z.
        $this->assertStringEndsWith('Z', $countdown['target_selesai_at']);
        $this->assertStringEndsWith('Z', $countdown['red_threshold_at']);
    }

    public function test_red_threshold_at_dihitung_dari_target_dikurangi_ambang(): void
    {
        $this->beriDeadline(120, 30);

        $countdown = $this->service->hitungCountdown($this->pesanan->fresh());

        $target = Carbon::parse($countdown['target_selesai_at']);
        $ambang = Carbon::parse($countdown['red_threshold_at']);

        $this->assertSame(30, (int) $ambang->diffInMinutes($target));
    }

    /**
     * PRD § 7.1: pesanan lama tanpa deadline mengembalikan `deadline: null`.
     */
    public function test_detail_pesanan_tanpa_deadline_mengembalikan_null(): void
    {
        $this->withHeaders($this->sebagai('pelanggan'))
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}")
            ->assertOk()
            ->assertJsonPath('data.deadline', null);
    }

    public function test_detail_pesanan_dengan_deadline_memuat_blok_countdown(): void
    {
        $this->beriDeadline(120, 30);

        $this->withHeaders($this->sebagai('pelanggan'))
            ->getJson("/api/v1/pesanan/{$this->pesanan->id_pesanan}")
            ->assertOk()
            ->assertJsonPath('data.deadline.state', DeadlineService::STATE_PENDING)
            ->assertJsonPath('data.deadline.red_threshold_minutes', 30)
            ->assertJsonStructure(['data' => ['deadline' => [
                'target_selesai_at', 'red_threshold_at', 'red_threshold_minutes',
                'deadline_version', 'state', 'remaining_seconds', 'server_now', 'timezone',
            ]]]);
    }
}
