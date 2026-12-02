<?php

namespace Tests\Feature\Admin;

use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use App\Services\PesananService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PesananKedaluwarsaTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // 05:00 UTC = 12:00 WIB.
        Carbon::setTestNow(Carbon::parse('2026-09-22 05:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_command_menolak_hanya_pesanan_menunggu_yang_slotnya_berakhir(): void
    {
        $slotLewat = $this->slot('08:30', '10:30', terisi: 2);
        $slotNanti = $this->slot('13:30', '15:30', terisi: 1);

        $kedaluwarsa = $this->pesanan($slotLewat->id_slot);
        $diterima = $this->pesanan($slotLewat->id_slot, Pesanan::STATUS_DITERIMA);
        $belumLewat = $this->pesanan($slotNanti->id_slot);
        $walkIn = $this->pesanan(null);

        $this->artisan('pesanan:kedaluwarsa')->assertSuccessful();
        $this->artisan('pesanan:kedaluwarsa')->assertSuccessful();

        $kedaluwarsa->refresh();
        $this->assertSame(Pesanan::STATUS_DITOLAK, $kedaluwarsa->status);
        $this->assertSame(PesananService::ALASAN_KEDALUWARSA, $kedaluwarsa->alasan_tolak);
        $this->assertSame(1, $kedaluwarsa->riwayatStatus()->where('status', Pesanan::STATUS_DITOLAK)->whereNull('diubah_oleh')->count());
        $this->assertSame(1, $kedaluwarsa->notifikasi()->count());
        $this->assertSame(1, $slotLewat->fresh()->terisi);

        $this->assertSame(Pesanan::STATUS_DITERIMA, $diterima->fresh()->status);
        $this->assertSame(Pesanan::STATUS_MENUNGGU, $belumLewat->fresh()->status);
        $this->assertSame(Pesanan::STATUS_MENUNGGU, $walkIn->fresh()->status);
    }

    /** Telat tidak langsung hangus: masih bisa dilayani sebagai walk-in sampai bengkel tutup. */
    public function test_pesanan_tanpa_kedatangan_hangus_saat_bengkel_tutup_bukan_saat_slot_berakhir(): void
    {
        $slot = $this->slot('08:30', '10:30', terisi: 2);
        $hangus = $this->pesanan($slot->id_slot, Pesanan::STATUS_DITERIMA);
        $datang = $this->pesanan($slot->id_slot, Pesanan::STATUS_DITERIMA);
        $datang->forceFill(['datang_at' => now()])->save();

        // 12:00 WIB: slot sudah lewat, bengkel masih buka.
        $this->artisan('pesanan:kedatangan')->assertSuccessful();
        $this->assertSame(Pesanan::STATUS_DITERIMA, $hangus->fresh()->status);

        // 17:31 WIB: bengkel sudah tutup.
        $this->travelTo(Carbon::parse('2026-09-22 10:31:00', 'UTC'));
        $this->artisan('pesanan:kedatangan')->assertSuccessful();
        $this->artisan('pesanan:kedatangan')->assertSuccessful();

        $this->assertSame(Pesanan::STATUS_DIBATALKAN, $hangus->fresh()->status);
        $this->assertNotNull($hangus->fresh()->tidak_datang_at);
        $this->assertSame(1, $slot->fresh()->terisi);
        $this->assertSame(1, $hangus->notifikasi()->where('judul', 'Pesanan Hangus')->count());
        $this->assertSame(Pesanan::STATUS_DITERIMA, $datang->fresh()->status);
    }

    public function test_mobil_datang_lalu_estimasi_tetap_kedaluwarsa_setelah_sehari(): void
    {
        $slot = $this->slot('12:30', '14:30');
        $pesanan = $this->pesanan($slot->id_slot, Pesanan::STATUS_DITERIMA);
        $layanan = JenisLayanan::create([
            'nama_layanan' => 'Servis Rem', 'kategori' => 'kaki-kaki', 'harga_jasa' => 120000, 'estimasi_menit' => 60, 'aktif' => true,
        ]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->patchJson(route('admin.pesanan.datang', $pesanan))->assertOk();
        $this->actingAs($admin)->postJson("/admin/pesanan/{$pesanan->id_pesanan}/layanan", [
            'id_layanan' => $layanan->id_layanan, 'alasan' => 'Rem perlu diperiksa segera.',
        ])->assertOk();
        $this->travel(3)->hours();
        $this->artisan('pesanan:kedatangan')->assertSuccessful();
        $this->assertSame(Pesanan::STATUS_DITERIMA, $pesanan->fresh()->status);
        $this->assertNull($pesanan->fresh()->tidak_datang_at);
        $this->travel(22)->hours();
        $this->artisan('persetujuan:kedaluwarsa')->assertSuccessful();
        $this->assertSame(Pesanan::STATUS_DIBATALKAN, $pesanan->fresh()->status);
        $this->assertNull($pesanan->fresh()->tidak_datang_at);
    }

    public function test_pengingat_jadwal_dikirim_sekali_untuk_setiap_batas(): void
    {
        $slot = $this->slot('13:30', '15:30');
        $pesanan = $this->pesanan($slot->id_slot, Pesanan::STATUS_DITERIMA);

        $this->artisan('pesanan:kedatangan')->assertSuccessful();
        $this->artisan('pesanan:kedatangan')->assertSuccessful();
        $this->assertSame(1, $pesanan->notifikasi()->where('judul', 'Pengingat Jadwal Servis')->count());

        $this->travelTo(Carbon::parse('2026-09-22 05:40:00', 'UTC'));
        $this->artisan('pesanan:kedatangan')->assertSuccessful();
        $this->artisan('pesanan:kedatangan')->assertSuccessful();
        $this->assertSame(2, $pesanan->notifikasi()->where('judul', 'Pengingat Jadwal Servis')->count());
    }

    public function test_pesanan_diterima_kurang_sejam_sebelum_slot_hanya_dapat_satu_pengingat(): void
    {
        $slot = $this->slot('12:30', '14:30');
        $pesanan = $this->pesanan($slot->id_slot, Pesanan::STATUS_DITERIMA);
        $this->artisan('pesanan:kedatangan')->assertSuccessful();
        $this->assertSame(1, $pesanan->notifikasi()->where('judul', 'Pengingat Jadwal Servis')->count());
        $this->assertNull($pesanan->fresh()->pengingat_hari_at);
        $this->assertNotNull($pesanan->fresh()->pengingat_jam_at);
    }

    public function test_dry_run_tidak_mengubah_data(): void
    {
        $pesanan = $this->pesanan($this->slot('08:30', '10:30')->id_slot);

        $this->artisan('pesanan:kedaluwarsa --dry-run')->assertSuccessful();

        $this->assertSame(Pesanan::STATUS_MENUNGGU, $pesanan->fresh()->status);
    }

    public function test_admin_tidak_dapat_menerima_pesanan_yang_slotnya_berakhir(): void
    {
        $admin = User::factory()->admin()->create();
        $mekanik = Mekanik::create(['nama' => 'Andi Mekanik', 'no_hp' => '081234567890']);
        $lewat = $this->pesanan($this->slot('08:30', '10:30')->id_slot);
        $nanti = $this->pesanan($this->slot('13:30', '15:30')->id_slot);

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.terima', $lewat), ['id_mekanik' => $mekanik->id_mekanik])
            ->assertStatus(422);
        $this->assertSame(Pesanan::STATUS_MENUNGGU, $lewat->fresh()->status);

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.terima', $nanti), ['id_mekanik' => $mekanik->id_mekanik])
            ->assertOk();
        $this->assertSame(Pesanan::STATUS_DITERIMA, $nanti->fresh()->status);
    }

    private function slot(string $mulai, string $selesai, int $terisi = 1): SlotJadwal
    {
        return SlotJadwal::create([
            'tanggal' => '2026-09-22',
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'kapasitas' => 4,
            'terisi' => $terisi,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
    }

    private function pesanan(?int $idSlot, string $status = Pesanan::STATUS_MENUNGGU): Pesanan
    {
        $this->urut++;
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => "N {$this->urut} KD",
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);

        return Pesanan::create([
            'kode_pesanan' => 'PMM-20260922-00'.$this->urut,
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $idSlot,
            'keluhan' => 'Mesin kasar',
            'status' => $status,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);
    }
}
