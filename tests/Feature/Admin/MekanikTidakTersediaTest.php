<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use App\Services\PenugasanMekanikService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mekanik yang sedang bertugas atau bentrok jadwal tidak boleh dipilih di UI penugasan.
 */
class MekanikTidakTersediaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $idPelanggan;

    private int $idMobil;

    private SlotJadwal $slot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $pelanggan = User::factory()->pelanggan()->create();
        $this->idPelanggan = $pelanggan->pelanggan->id_pelanggan;
        $this->idMobil = Mobil::create([
            'id_pelanggan' => $this->idPelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ])->id_mobil;

        $this->slot = SlotJadwal::create([
            'tanggal' => '2026-12-05',
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:30',
            'kapasitas' => 2,
            'terisi' => 1,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
    }

    public function test_mekanik_bentrok_slot_masuk_daftar_tidak_tersedia(): void
    {
        $mekanik = Mekanik::create(['nama' => 'Andi Wijaya']);
        $lain = $this->pesanan('PMM-20261205-001', $this->slot->id_slot);

        Pengerjaan::create([
            'id_pesanan' => $lain->id_pesanan,
            'id_mekanik' => $mekanik->id_mekanik,
            'peran' => Pengerjaan::PERAN_PENANGGUNG_JAWAB,
            'waktu_mulai' => now(),
        ]);

        $pesananBaru = $this->pesanan('PMM-20261205-002', $this->slot->id_slot);
        $hasil = app(PenugasanMekanikService::class)->tidakTersediaUntuk($pesananBaru);

        $this->assertArrayHasKey($mekanik->id_mekanik, $hasil);
        $this->assertStringContainsString('bentrok jadwal', $hasil[$mekanik->id_mekanik]);
    }

    public function test_endpoint_mengembalikan_mekanik_tidak_tersedia(): void
    {
        $mekanik = Mekanik::create(['nama' => 'Andi Wijaya']);
        $lain = $this->pesanan('PMM-20261205-003', $this->slot->id_slot);

        Pengerjaan::create([
            'id_pesanan' => $lain->id_pesanan,
            'id_mekanik' => $mekanik->id_mekanik,
            'waktu_mulai' => now(),
        ]);

        $pesananBaru = $this->pesanan('PMM-20261205-004', $this->slot->id_slot);

        $this->actingAs($this->admin)
            ->getJson(route('admin.pesanan.mekanik.tidak-tersedia', $pesananBaru))
            ->assertOk()
            ->assertJsonPath('data.0.id_mekanik', $mekanik->id_mekanik)
            ->assertJsonPath('data.0.alasan', fn ($alasan) => str_contains($alasan, 'bentrok jadwal'));
    }

    public function test_halaman_detail_menonaktifkan_opsi_mekanik_sibuk(): void
    {
        $mekanik = Mekanik::create(['nama' => 'Andi Wijaya']);
        $lain = $this->pesanan('PMM-20261205-005', $this->slot->id_slot);

        Pengerjaan::create([
            'id_pesanan' => $lain->id_pesanan,
            'id_mekanik' => $mekanik->id_mekanik,
            'waktu_mulai' => now(),
        ]);

        $pesananBaru = $this->pesanan('PMM-20261205-006', $this->slot->id_slot);

        $this->actingAs($this->admin)
            ->get(route('admin.pesanan.show', $pesananBaru))
            ->assertOk()
            ->assertSee('tidak dapat dipilih')
            ->assertSee('bentrok jadwal dengan', false);
    }

    private function pesanan(string $kode, ?int $idSlot): Pesanan
    {
        return Pesanan::create([
            'kode_pesanan' => $kode,
            'id_pelanggan' => $this->idPelanggan,
            'id_mobil' => $this->idMobil,
            'id_slot' => $idSlot,
            'keluhan' => 'Mesin bergetar.',
            'status' => Pesanan::STATUS_DITERIMA,
            'total_biaya' => 150000,
            'waktu_pesan' => now(),
        ]);
    }
}
