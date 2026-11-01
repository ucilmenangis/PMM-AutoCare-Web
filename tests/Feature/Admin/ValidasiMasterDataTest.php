<?php

namespace Tests\Feature\Admin;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\Sparepart;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ValidasiMasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_sparepart_gratis_atau_stok_tidak_wajar_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $data = ['nama' => 'Busi Iridium', 'satuan' => 'pcs', 'harga' => 50000, 'stok' => 10, 'stok_minimal' => 2];

        $this->actingAs($admin)
            ->postJson(route('admin.sparepart.store'), [...$data, 'harga' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['harga']);

        $this->actingAs($admin)
            ->postJson(route('admin.sparepart.store'), [...$data, 'stok' => Sparepart::STOK_MAKS + 1])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stok']);

        $this->actingAs($admin)
            ->postJson(route('admin.sparepart.store'), $data)
            ->assertOk();

        $this->assertSame(1, Sparepart::count());
    }

    public function test_nama_dan_keahlian_mekanik_wajib_mengandung_huruf(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.mekanik.store'), ['nama' => '12345', 'keahlian' => ['999'], 'no_hp' => '081234567890'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama', 'keahlian.0']);

        $this->actingAs($admin)
            ->postJson(route('admin.mekanik.store'), ['nama' => 'Budi 2', 'keahlian' => ['Mesin'], 'no_hp' => '081234567890'])
            ->assertOk();
    }

    public function test_dashboard_selesai_hari_ini_memakai_waktu_selesai_bukan_waktu_edit(): void
    {
        // 03:00 UTC = 10:00 WIB tanggal 30 September.
        Carbon::setTestNow(Carbon::parse('2026-09-30 03:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;

        $urut = 0;
        $buat = function (string $kode, string $waktuSelesai) use ($pelanggan, &$urut): Pesanan {
            $urut++;
            $mobil = Mobil::create([
                'id_pelanggan' => $pelanggan->id_pelanggan, 'plat_nomor' => "N 10{$urut} DB",
                'merk' => 'Toyota', 'tipe' => 'Avanza', 'tahun' => 2018,
            ]);
            $pesanan = Pesanan::create([
                'kode_pesanan' => $kode, 'id_pelanggan' => $pelanggan->id_pelanggan, 'id_mobil' => $mobil->id_mobil,
                'keluhan' => 'Servis', 'status' => Pesanan::STATUS_SELESAI, 'kanal_pesan' => Pesanan::KANAL_WEB,
                'total_biaya' => 100000, 'waktu_pesan' => '2026-09-28 01:00:00',
            ]);
            $pesanan->riwayatStatus()->create(['status' => Pesanan::STATUS_SELESAI, 'waktu' => $waktuSelesai]);

            return $pesanan;
        };

        // Selesai kemarin, tapi baru disentuh hari ini: tidak dihitung.
        $kemarin = $buat('PMM-20260929-001', '2026-09-29 08:00:00');
        $kemarin->touch();
        // Selesai hari ini jam 09:30 WIB.
        $buat('PMM-20260930-001', '2026-09-30 02:30:00');

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('ringkasan', fn (array $r) => $r['selesai_hari_ini'] === 1);
    }
}
