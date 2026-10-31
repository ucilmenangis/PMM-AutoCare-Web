<?php

namespace Tests\Feature\Deadline;

use App\Models\Mekanik;
use App\Models\Pesanan;
use App\Services\DeadlineService;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;

/**
 * Penetapan deadline lewat aksi admin "Terima Pesanan" (keputusan PO no.1).
 *
 * Deadline ditetapkan SAAT pesanan diterima, bukan saat mekanik mulai.
 * Form admin mengirim DURASI dalam menit. Hitung mundur dimulai saat mobil
 * dijadwalkan datang: jam mulai slot bila masih nanti, atau sekarang bila slot
 * sudah mulai atau pesanan tanpa slot. Bila dikosongkan, pesanan tetap diterima
 * dan mobile menerima `deadline: null`.
 */
class DeadlineSaatTerimaTest extends DeadlineTestCase
{
    private Mekanik $mekanik;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pesanan->update(['status' => Pesanan::STATUS_MENUNGGU]);

        $this->mekanik = Mekanik::create([
            'nama' => 'Andi Wijaya',
            'spesialis' => 'mesin',
            'aktif' => true,
        ]);
    }

    public function test_admin_dapat_menetapkan_deadline_saat_menerima_pesanan(): void
    {
        $response = $this->terimaDenganDurasi(45, threshold: 30);

        $response->assertOk()->assertJsonPath('status', 'success');

        $this->pesanan->refresh();
        $this->assertSame(Pesanan::STATUS_DITERIMA, $this->pesanan->status);
        $this->assertSame(1, $this->pesanan->deadline_version);
        $this->assertSame(30, $this->pesanan->red_threshold_minutes);
        $this->assertNotNull($this->pesanan->target_selesai_at);
    }

    /**
     * Mobil dijadwalkan besok 08:00: target dihitung dari jam itu, bukan dari
     * saat admin menekan Terima, supaya pesanan tidak "lewat target" sebelum
     * mobilnya datang.
     */
    public function test_target_dihitung_dari_jam_mulai_slot_bila_mobil_datang_nanti(): void
    {
        $mulaiSlot = WaktuBisnis::gabung($this->pesanan->slot->tanggal, '08:00');

        $this->terimaDenganDurasi(45)->assertOk();

        $this->assertTargetSama($mulaiSlot->copy()->addMinutes(45));
    }

    /** Slot sudah mulai (mobil sudah di bengkel): target dihitung dari sekarang. */
    public function test_target_dihitung_dari_sekarang_bila_slot_sudah_mulai(): void
    {
        $slot = $this->pesanan->slot;
        $slot->update(['tanggal' => today()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '10:00']);
        $this->travelTo(WaktuBisnis::gabung(today()->toDateString(), '09:00'));

        $this->terimaDenganDurasi(45)->assertOk();

        $this->assertTargetSama(WaktuBisnis::sekarang()->addMinutes(45));
    }

    /** Pesanan tanpa slot (walk-in): target dihitung dari sekarang. */
    public function test_target_walk_in_dihitung_dari_sekarang(): void
    {
        $this->pesanan->update(['id_slot' => null]);
        $this->travelTo(now()->startOfMinute());

        $this->terimaDenganDurasi(45)->assertOk();

        $this->assertTargetSama(WaktuBisnis::sekarang()->addMinutes(45));
    }

    private function terimaDenganDurasi(int $menit, ?int $threshold = null): TestResponse
    {
        return $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", array_filter([
                'id_mekanik' => $this->mekanik->id_mekanik,
                'durasi_target_menit' => $menit,
                'red_threshold_minutes' => $threshold,
            ], fn ($nilai) => $nilai !== null));
    }

    private function assertTargetSama(Carbon $harapan): void
    {
        $this->assertSame(
            $harapan->copy()->utc()->format('Y-m-d H:i'),
            $this->pesanan->fresh()->target_selesai_at->copy()->utc()->format('Y-m-d H:i'),
        );
    }

    /**
     * Saran dari estimasi layanan (105 menit pada fixture) dipakai sebagai
     * batas MAKSIMAL — durasi di atasnya ditolak 422.
     */
    public function test_durasi_melebihi_saran_estimasi_ditolak(): void
    {
        $this->assertSame(105, $this->saranMenit());

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'id_mekanik' => $this->mekanik->id_mekanik,
                'durasi_target_menit' => 106,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('durasi_target_menit');

        $this->assertSame(Pesanan::STATUS_MENUNGGU, $this->pesanan->fresh()->status);
    }

    public function test_durasi_sama_dengan_saran_estimasi_diterima(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'id_mekanik' => $this->mekanik->id_mekanik,
                'durasi_target_menit' => 105,
            ])
            ->assertOk();

        $this->assertNotNull($this->pesanan->fresh()->target_selesai_at);
    }

    /**
     * Sanitasi penting: ambang merah lebih besar dari perkiraan selesai
     * ditolak — kalau tidak, warning sudah menyala sejak pesanan diterima.
     */
    public function test_ambang_merah_melebihi_durasi_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'id_mekanik' => $this->mekanik->id_mekanik,
                'durasi_target_menit' => 45,
                'red_threshold_minutes' => 46,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('red_threshold_minutes');

        $this->assertSame(Pesanan::STATUS_MENUNGGU, $this->pesanan->fresh()->status);
    }

    public function test_ambang_merah_sama_dengan_durasi_diterima(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'id_mekanik' => $this->mekanik->id_mekanik,
                'durasi_target_menit' => 45,
                'red_threshold_minutes' => 45,
            ])
            ->assertOk();
    }

    public function test_durasi_nol_atau_negatif_ditolak(): void
    {
        foreach ([0, -5] as $durasi) {
            $this->pesanan->update(['status' => Pesanan::STATUS_MENUNGGU]);
            $this->actingAs($this->admin)
                ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                    'id_mekanik' => $this->mekanik->id_mekanik,
                    'durasi_target_menit' => $durasi,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('durasi_target_menit');

            $this->assertSame(Pesanan::STATUS_MENUNGGU, $this->pesanan->fresh()->status);
        }
    }

    /**
     * Pesanan tanpa layanan tidak punya saran — plafon aman 120 menit dari
     * THRESHOLD_MAKS berlaku, dan durasi boleh diisi di bawahnya.
     */
    public function test_tanpa_layanan_durasi_di_bawah_plafon_diterima(): void
    {
        $this->pesanan->detailLayanan()->delete();

        $this->assertSame(0, $this->pesanan->fresh()->totalEstimasiMenit());

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'id_mekanik' => $this->mekanik->id_mekanik,
                'durasi_target_menit' => 90,
            ])
            ->assertOk();

        $this->assertNotNull($this->pesanan->fresh()->target_selesai_at);
    }

    /**
     * Keputusan PO no.9: deadline boleh kosong; pesanan tetap diterima.
     */
    public function test_pesanan_tetap_diterima_bila_deadline_dikosongkan(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'id_mekanik' => $this->mekanik->id_mekanik,
            ])
            ->assertOk();

        $this->pesanan->refresh();
        $this->assertSame(Pesanan::STATUS_DITERIMA, $this->pesanan->status);
        $this->assertSame(0, $this->pesanan->deadline_version);
        $this->assertNull($this->pesanan->target_selesai_at);
    }

    public function test_durasi_mengabaikan_datetime_lama(): void
    {
        // Pengaman bila client tua masih mengirim string datetime: yang
        // dihormati hanya durasi menit, `target_selesai_at` diabaikan.
        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'id_mekanik' => $this->mekanik->id_mekanik,
                'target_selesai_at' => $this->targetWeb(-1),
                'durasi_target_menit' => 45,
            ])
            ->assertOk();

        $target = $this->pesanan->fresh()->target_selesai_at;

        $this->assertNotNull($target);
        $this->assertTrue($target->isFuture(), 'Target harus dihitung dari durasi, bukan datetime lama.');
        $this->assertGreaterThanOrEqual(44 * 60, now()->diffInSeconds($target));
    }

    public function test_mekanik_tetap_wajib_diisi(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'durasi_target_menit' => 60,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('id_mekanik');
    }

    public function test_saran_target_dari_estimasi_layanan_dikirim_ke_tombol(): void
    {
        // Halaman daftar pesanan memuat tombol Proses dengan saran estimasi.
        $this->actingAs($this->admin)
            ->get('/admin/pesanan?status=menunggu')
            ->assertOk()
            // 45 + 60 menit dari dua layanan pada fixture.
            ->assertSee('data-estimasi-menit="105"', false);
    }

    public function test_dashboard_memuat_saran_estimasi_pada_tombol_proses(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('data-estimasi-menit="105"', false);
    }

    /**
     * Alur lengkap: terima → timeline memuat peristiwa deadline.
     */
    public function test_penetapan_deadline_tercatat_di_riwayat_status(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'id_mekanik' => $this->mekanik->id_mekanik,
                'durasi_target_menit' => 45,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tb_riwayat_status', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'jenis_peristiwa' => 'deadline_set',
        ]);
    }

    /**
     * Pesanan ber-deadline yang baru diterima berada di state `pending`,
     * karena mekanik belum mulai mengerjakan.
     */
    public function test_state_awal_adalah_pending(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/terima", [
                'id_mekanik' => $this->mekanik->id_mekanik,
                'durasi_target_menit' => 60,
            ])
            ->assertOk();

        $countdown = app(DeadlineService::class)->hitungCountdown($this->pesanan->fresh());

        $this->assertSame(DeadlineService::STATE_PENDING, $countdown['state']);
    }
}
