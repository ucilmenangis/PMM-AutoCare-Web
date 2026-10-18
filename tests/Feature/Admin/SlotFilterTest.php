<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\SlotJadwal;
use App\Models\User;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Filter rentang waktu & status pada tabel slot (halaman /admin/slot).
 *
 * Dua kelompok filter yang diuji:
 *   1. Preset waktu: semua-riwayat, bulan-lalu, 7-hari-terakhir, kemarin,
 *      hari-ini, besok, 7-hari, bulan-ini + rentang manual.
 *   2. Status: dibuka, ditutup, penuh (turunan: terisi >= kapasitas).
 */
class SlotFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());

        // Kuota maksimal diikat ke jumlah mekanik aktif (temuan BA #6).
        Mekanik::create(['nama' => 'Andi Wijaya', 'spesialis' => 'mesin', 'aktif' => true]);
        Mekanik::create(['nama' => 'Joko Susilo', 'spesialis' => 'kaki-kaki', 'aktif' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Buat slot pada tanggal tertentu relatif hari ini (WIB).
     *
     * Jam dipilih dari template slot harian di config agar selalu berada
     * di dalam jam operasional bengkel, walau jam buka/tutup diubah.
     */
    private function buatSlot(int $offsetHari, ?string $jam = null, array $ganti = []): SlotJadwal
    {
        [$jamMulai, $jamSelesai] = $this->jamTemplate($jam);

        return SlotJadwal::create(array_merge([
            'tanggal' => WaktuBisnis::hariIni()->addDays($offsetHari)->toDateString(),
            'jam_mulai' => $jamMulai,
            'jam_selesai' => $jamSelesai,
            'kapasitas' => 2,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ], $ganti));
    }

    /**
     * Ambil satu pasangan jam dari template yang digenerate otomatis.
     */
    private function jamTemplate(?string $jam = null): array
    {
        if ($jam !== null) {
            return [$jam, date('H:i', strtotime($jam) + 3600)];
        }

        $buka = config('app.jam_buka', '08:30:00');
        $durasi = (int) config('app.template_slot_durasi', 120);

        $mulai = substr($buka, 0, 5);
        $selesai = date('H:i', strtotime($buka) + $durasi * 60);

        return [$mulai, $selesai];
    }

    /**
     * Penanda unik satu baris slot di tabel: `SLOT-YYYYMMDD-{id}`.
     *
     * Dipakai untuk assertion alih-alih `assertSee('08:00')`, karena jam
     * seperti "08:00" juga muncul sebagai `value` bawaan input di modal
     * tambah/edit slot — assertion berbasis jam akan selalu positif palsu.
     */
    private function penanda(SlotJadwal $slot): string
    {
        return 'SLOT-'.$slot->tanggal->format('Ymd').'-'.str_pad($slot->id_slot, 2, '0', STR_PAD_LEFT);
    }

    // ==================================================================
    // Preset rentang waktu
    // ==================================================================

    public function test_preset_hari_ini_hanya_menampilkan_slot_hari_ini(): void
    {
        $hariIni = $this->buatSlot(0);
        $besok = $this->buatSlot(1);

        $this->get('/admin/slot?preset=hari-ini')
            ->assertOk()
            ->assertSee($this->penanda($hariIni))
            ->assertDontSee($this->penanda($besok));
    }

    /**
     * Preset ke depan (besok, 7 hari, bulan ini) sengaja tidak disediakan:
     * `slot:buat-otomatis` hanya mengisi hari berjalan, jadi rentang itu
     * selalu kosong. Nilai preset lama harus jatuh ke rentang default.
     */
    public function test_preset_ke_depan_tidak_lagi_dikenal(): void
    {
        $hariIni = $this->buatSlot(0);
        $besok = $this->buatSlot(1, '13:30');

        foreach (['besok', '7-hari', 'bulan-ini'] as $presetLama) {
            $this->get('/admin/slot?preset='.$presetLama)
                ->assertOk()
                // Default = hari ini s/d +6 hari, jadi keduanya tetap tampil.
                ->assertSee($this->penanda($hariIni))
                ->assertSee($this->penanda($besok));
        }
    }

    public function test_preset_kemarin_hanya_menampilkan_slot_kemarin(): void
    {
        $hariIni = $this->buatSlot(0);
        $kemarin = $this->buatSlot(-1, '13:30');

        $this->get('/admin/slot?preset=kemarin')
            ->assertOk()
            ->assertSee($this->penanda($kemarin))
            ->assertDontSee($this->penanda($hariIni));
    }

    public function test_preset_7_hari_terakhir_mencakup_hari_ini_dan_enam_hari_ke_belakang(): void
    {
        $hariIni = $this->buatSlot(0);
        $hariKeenam = $this->buatSlot(-6, '13:30');
        $diLuarJendela = $this->buatSlot(-7, '15:30');

        $this->get('/admin/slot?preset=7-hari-terakhir')
            ->assertOk()
            ->assertSee($this->penanda($hariIni))
            ->assertSee($this->penanda($hariKeenam))
            ->assertDontSee($this->penanda($diLuarJendela));
    }

    public function test_preset_7_hari_terakhir_tidak_menampilkan_hari_besok(): void
    {
        $besok = $this->buatSlot(1);

        $this->get('/admin/slot?preset=7-hari-terakhir')
            ->assertOk()
            ->assertDontSee($this->penanda($besok));
    }

    public function test_preset_bulan_lalu_mencakup_seluruh_bulan_lalu(): void
    {
        // Tanggal dipatok di tengah bulan agar "sebulan ke belakang" tidak
        // bergantung pada tanggal sekian berjalan.
        Carbon::setTestNow(Carbon::parse('2026-10-15 03:00:00', 'UTC'));

        $bulanLalu = WaktuBisnis::hariIni()->subMonthNoOverflow();
        $slotBulanLalu = $this->buatSlot(-20);

        $this->get('/admin/slot?preset=bulan-lalu')
            ->assertOk()
            ->assertSeeText($bulanLalu->copy()->startOfMonth()->translatedFormat('d M Y'))
            ->assertSeeText($bulanLalu->copy()->endOfMonth()->translatedFormat('d M Y'))
            ->assertSee($this->penanda($slotBulanLalu));
    }

    public function test_preset_bulan_lalu_tidak_bocor_ke_bulan_ini(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-15 03:00:00', 'UTC'));

        $slotBulanIni = $this->buatSlot(0);

        $this->get('/admin/slot?preset=bulan-lalu')
            ->assertOk()
            ->assertDontSee($this->penanda($slotBulanIni));
    }

    /**
     * 31 Maret dikurangi sebulan harus mendarat di akhir Februari, bukan
     * melompat ke 3 Maret — penjaga `subMonthNoOverflow()`.
     */
    public function test_bulan_lalu_dari_31_maret_mendarat_di_februari(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-31 03:00:00', 'UTC'));

        $this->get('/admin/slot?preset=bulan-lalu')
            ->assertOk()
            ->assertSeeText('01 Feb 2026')
            ->assertSeeText('28 Feb 2026');
    }

    public function test_preset_semua_riwayat_menampilkan_slot_terlama_dan_terbaru(): void
    {
        $terlama = $this->buatSlot(-30);
        $terbaru = $this->buatSlot(30, '13:30');

        $this->get('/admin/slot?preset=semua-riwayat')
            ->assertOk()
            ->assertSee($this->penanda($terlama))
            ->assertSee($this->penanda($terbaru))
            ->assertSeeText($this->rentangLabel($terlama, $terbaru));
    }

    public function test_preset_semua_riwayat_saat_tabel_kosong_tidak_error(): void
    {
        $this->get('/admin/slot?preset=semua-riwayat')
            ->assertOk()
            ->assertSeeText('Belum ada slot pada periode ini');
    }

    public function test_preset_semua_riwayat_mempertahankan_status(): void
    {
        $this->get('/admin/slot?status=dibuka')
            ->assertOk()
            ->assertSee('preset=semua-riwayat&amp;status=dibuka', false);
    }

    /** Label rentang seperti yang dirender footer filter: "d M Y – d M Y". */
    private function rentangLabel(SlotJadwal $awal, SlotJadwal $akhir): string
    {
        return $awal->tanggal->translatedFormat('d M Y').' – '.$akhir->tanggal->translatedFormat('d M Y');
    }

    // ==================================================================
    // Rentang manual
    // ==================================================================

    public function test_rentang_manual_dihormati(): void
    {
        $diDalamRentang = $this->buatSlot(2);
        $diLuarRentang = $this->buatSlot(10);

        $dari = WaktuBisnis::hariIni()->addDays(1)->toDateString();
        $sampai = WaktuBisnis::hariIni()->addDays(5)->toDateString();

        $this->get("/admin/slot?dari={$dari}&sampai={$sampai}")
            ->assertOk()
            ->assertSee($this->penanda($diDalamRentang))
            ->assertDontSee($this->penanda($diLuarRentang));
    }

    public function test_rentang_terbalik_ditukar_otomatis(): void
    {
        $slot = $this->buatSlot(3);

        $dari = WaktuBisnis::hariIni()->addDays(5)->toDateString();
        $sampai = WaktuBisnis::hariIni()->addDays(1)->toDateString();

        $this->get("/admin/slot?dari={$dari}&sampai={$sampai}")
            ->assertOk()
            ->assertSee($this->penanda($slot));
    }

    // ==================================================================
    // Filter status
    // ==================================================================

    public function test_filter_status_dibuka(): void
    {
        $dibuka = $this->buatSlot(-1, '08:30', ['status' => SlotJadwal::STATUS_DIBUKA]);
        $ditutup = $this->buatSlot(-1, '10:30', ['status' => SlotJadwal::STATUS_DITUTUP]);

        $this->get('/admin/slot?preset=kemarin&status=dibuka')
            ->assertOk()
            ->assertSee($this->penanda($dibuka))
            ->assertDontSee($this->penanda($ditutup));
    }

    public function test_filter_status_ditutup(): void
    {
        $dibuka = $this->buatSlot(-1, '08:30', ['status' => SlotJadwal::STATUS_DIBUKA]);
        $ditutup = $this->buatSlot(-1, '10:30', ['status' => SlotJadwal::STATUS_DITUTUP]);

        $this->get('/admin/slot?preset=kemarin&status=ditutup')
            ->assertOk()
            ->assertSee($this->penanda($ditutup))
            ->assertDontSee($this->penanda($dibuka));
    }

    /**
     * "Penuh" adalah kondisi turunan (terisi >= kapasitas), bukan status
     * tersimpan — saringnya lewat perbandingan kolom.
     */
    public function test_filter_status_penuh(): void
    {
        $kosong = $this->buatSlot(-1, '08:30', ['kapasitas' => 2, 'terisi' => 0]);
        $penuh = $this->buatSlot(-1, '10:30', ['kapasitas' => 2, 'terisi' => 2]);

        $this->get('/admin/slot?preset=kemarin&status=penuh')
            ->assertOk()
            ->assertSee($this->penanda($penuh))
            ->assertDontSee($this->penanda($kosong));
    }

    public function test_status_kosong_menampilkan_semua(): void
    {
        $a = $this->buatSlot(1, '08:30', ['status' => SlotJadwal::STATUS_DIBUKA]);
        $b = $this->buatSlot(1, '10:30', ['status' => SlotJadwal::STATUS_DITUTUP]);
        $c = $this->buatSlot(1, '13:30', ['kapasitas' => 2, 'terisi' => 2]);

        // Tanpa preset → rentang default (hari ini s/d +6) memuat ketiganya.
        $this->get('/admin/slot')
            ->assertOk()
            ->assertSee($this->penanda($a))
            ->assertSee($this->penanda($b))
            ->assertSee($this->penanda($c));
    }

    // ==================================================================
    // Kombinasi & UI
    // ==================================================================

    public function test_preset_dan_status_dapat_digabung(): void
    {
        $cocok = $this->buatSlot(-1, '08:30', ['status' => SlotJadwal::STATUS_DIBUKA]);
        $tanggalBeda = $this->buatSlot(-3, '08:30', ['status' => SlotJadwal::STATUS_DIBUKA]);
        $statusDitutup = $this->buatSlot(-1, '10:30', ['status' => SlotJadwal::STATUS_DITUTUP]);

        // Preset "kemarin" + status "dibuka" → hanya slot pertama yang cocok.
        $this->get('/admin/slot?preset=kemarin&status=dibuka')
            ->assertOk()
            ->assertSee($this->penanda($cocok))
            ->assertDontSee($this->penanda($tanggalBeda))
            ->assertDontSee($this->penanda($statusDitutup));
    }

    public function test_halaman_memuat_kontrol_filter(): void
    {
        $this->get('/admin/slot')
            ->assertOk()
            ->assertSeeText('Rentang Waktu')
            ->assertSeeText('Semua Riwayat')
            ->assertSeeText('Bulan Lalu')
            ->assertSeeText('7 Hari Terakhir')
            ->assertSeeText('Kemarin')
            ->assertSeeText('Hari Ini')
            ->assertSeeText('Status Slot')
            ->assertSeeText('Semua')
            ->assertSeeText('Dibuka')
            ->assertSeeText('Penuh')
            ->assertSeeText('Ditutup')
            ->assertSee('id="filter-dari"', false)
            ->assertSee('id="filter-sampai"', false);
    }

    /**
     * Saat ada filter berjalan, tombol menampilkan penanda jumlah dan panel
     * menyediakan jalan pintas reset.
     */
    public function test_filter_aktif_menampilkan_penanda_dan_reset(): void
    {
        $this->get('/admin/slot?preset=besok&status=dibuka')
            ->assertOk()
            ->assertSeeText('Reset')
            // Penanda jumlah filter aktif pada tombol (2 filter: preset + status).
            ->assertSee('data-filter-toggle', false);
    }

    public function test_tanpa_filter_tidak_ada_penanda_aktif(): void
    {
        $this->get('/admin/slot')
            ->assertOk()
            ->assertDontSeeText('Reset');
    }

    /**
     * Mengklik preset harus mempertahankan filter status yang sedang aktif.
     */
    public function test_tautan_preset_mempertahankan_status(): void
    {
        $this->get('/admin/slot?status=dibuka')
            ->assertOk()
            ->assertSee('preset=semua-riwayat&amp;status=dibuka', false)
            ->assertSee('preset=hari-ini&amp;status=dibuka', false);
    }

    public function test_preset_tidak_dikenal_diabaikan(): void
    {
        $this->buatSlot(0, '08:00');

        // Preset ngawur → jatuh ke rentang default, tidak error.
        $this->get('/admin/slot?preset=ngawur')
            ->assertOk()
            ->assertSee('08:00');
    }
}
