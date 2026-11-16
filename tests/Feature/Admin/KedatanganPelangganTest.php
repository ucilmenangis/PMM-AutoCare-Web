<?php

namespace Tests\Feature\Admin;

use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pesanan diterima tapi pelanggan tidak datang (dibatalkan admin) atau datang
 * terlambat (dilayani sebagai walk-in). Keduanya baru boleh setelah jam mulai
 * slot ditambah toleransi keterlambatan.
 */
class KedatanganPelangganTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private SlotJadwal $slot;

    private Pesanan $pesanan;

    protected function setUp(): void
    {
        parent::setUp();

        // Slot 08:30 sampai 10:30 WIB; toleransi 15 menit berakhir 08:45.
        $this->travelTo(Carbon::parse('2026-11-02 09:00', 'Asia/Jakarta'));

        $this->admin = User::factory()->admin()->create();
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);

        $this->slot = SlotJadwal::create([
            'tanggal' => '2026-11-02',
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:30',
            'kapasitas' => 4,
            'terisi' => 1,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20261102-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $this->slot->id_slot,
            'keluhan' => 'Rem berbunyi saat berhenti.',
            'status' => Pesanan::STATUS_DITERIMA,
            'total_biaya' => 0,
            'waktu_pesan' => now()->subDay(),
        ]);

        Pengerjaan::create([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'id_mekanik' => Mekanik::create(['nama' => 'Andi Wijaya', 'aktif' => true])->id_mekanik,
            'peran' => Pengerjaan::PERAN_PENANGGUNG_JAWAB,
            'dicatat_oleh' => $this->admin->id_user,
        ]);
    }

    public function test_tidak_datang_membatalkan_pesanan_dan_mengembalikan_kuota(): void
    {
        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.tidak-datang', $this->pesanan))
            ->assertOk();

        $this->pesanan->refresh();
        $this->assertSame(Pesanan::STATUS_DIBATALKAN, $this->pesanan->status);
        $this->assertSame(0, $this->slot->fresh()->terisi);
        // Mekanik belum mulai, jadi penugasannya dihapus dan mekanik bebas lagi.
        $this->assertSame(0, $this->pesanan->pengerjaan()->count());
        $this->assertStringContainsString('tidak datang', $this->pesanan->riwayatStatus()->latest('id_riwayat')->value('keterangan'));
        $this->assertDatabaseHas('tb_notifikasi', ['id_pesanan' => $this->pesanan->id_pesanan, 'judul' => 'Pesanan Hangus']);
        $this->actingAs($this->admin)->get(route('admin.pesanan.show', $this->pesanan))->assertSee('Pesanan Hangus');
    }

    public function test_notifikasi_blokir_hanya_dikirim_saat_blokir_baru_terbentuk(): void
    {
        foreach ([2, 1] as $hari) {
            $lama = $this->pesanan->replicate();
            $lama->kode_pesanan = 'PMM-LAMA-'.$hari;
            $lama->status = Pesanan::STATUS_DIBATALKAN;
            $lama->tidak_datang_at = now()->subDays($hari);
            $lama->save();
        }
        $this->actingAs($this->admin)->patchJson(route('admin.pesanan.tidak-datang', $this->pesanan))->assertOk();
        $this->assertSame(1, $this->pesanan->notifikasi()->where('judul', 'Booking Diblokir')->count());
        $berikut = $this->pesanan->replicate();
        $berikut->kode_pesanan = 'PMM-LAMA-4';
        $berikut->status = Pesanan::STATUS_DITERIMA;
        $berikut->tidak_datang_at = null;
        $berikut->save();
        $this->actingAs($this->admin)->patchJson(route('admin.pesanan.tidak-datang', $berikut))->assertOk();
        $this->assertSame(0, $berikut->notifikasi()->where('judul', 'Booking Diblokir')->count());
    }

    public function test_mobil_datang_tidak_dibatalkan_otomatis(): void
    {
        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.datang', $this->pesanan))
            ->assertOk();

        $this->assertNotNull($this->pesanan->fresh()->datang_at);
        $this->artisan('pesanan:kedatangan')->assertSuccessful();
        $this->assertSame(Pesanan::STATUS_DITERIMA, $this->pesanan->fresh()->status);
    }

    public function test_tidak_datang_sebelum_toleransi_habis_ditolak(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 08:40', 'Asia/Jakarta'));

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.tidak-datang', $this->pesanan))
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $pesan) => str_contains($pesan, '08:45'));

        $this->assertSame(Pesanan::STATUS_DITERIMA, $this->pesanan->fresh()->status);
        $this->assertSame(1, $this->slot->fresh()->terisi);
    }

    public function test_tidak_datang_hanya_untuk_pesanan_diterima(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_DIKERJAKAN]);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.tidak-datang', $this->pesanan))
            ->assertStatus(422);

        $this->assertSame(Pesanan::STATUS_DIKERJAKAN, $this->pesanan->fresh()->status);
    }

    public function test_pesanan_tanpa_slot_boleh_ditandai_tidak_datang_kapan_saja(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 07:00', 'Asia/Jakarta'));
        $this->pesanan->update(['id_slot' => null]);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.tidak-datang', $this->pesanan))
            ->assertOk();

        $this->assertSame(Pesanan::STATUS_DIBATALKAN, $this->pesanan->fresh()->status);
    }

    public function test_terlambat_dijadikan_walk_in_melepas_slot(): void
    {
        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.walk-in', $this->pesanan))
            ->assertOk();

        $this->pesanan->refresh();
        $this->assertSame(Pesanan::STATUS_DITERIMA, $this->pesanan->status);
        $this->assertNull($this->pesanan->id_slot);
        $this->assertSame(0, $this->slot->fresh()->terisi);
        $this->assertSame(1, $this->pesanan->pengerjaan()->count());
        $this->assertSame(
            $this->slot->id_slot,
            $this->pesanan->riwayatStatus()->latest('id_riwayat')->first()->metadata['id_slot_lama'],
        );
        $this->assertDatabaseHas('tb_notifikasi', ['id_pesanan' => $this->pesanan->id_pesanan, 'judul' => 'Dilayani sebagai Antrean Langsung']);
    }

    public function test_walk_in_setelah_slot_berakhir_tetap_boleh(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 11:15', 'Asia/Jakarta'));

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.walk-in', $this->pesanan))
            ->assertOk();

        $this->assertNull($this->pesanan->fresh()->id_slot);
    }

    public function test_walk_in_sebelum_toleransi_habis_ditolak(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 08:40', 'Asia/Jakarta'));

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.walk-in', $this->pesanan))
            ->assertStatus(422);

        $this->assertSame($this->slot->id_slot, $this->pesanan->fresh()->id_slot);
    }

    public function test_walk_in_tanpa_slot_ditolak(): void
    {
        $this->pesanan->update(['id_slot' => null]);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.walk-in', $this->pesanan))
            ->assertStatus(422);
    }

    public function test_pemilik_tidak_dapat_menandai_kedatangan(): void
    {
        $pemilik = User::factory()->pemilik()->create();

        $this->actingAs($pemilik)->patchJson(route('admin.pesanan.tidak-datang', $this->pesanan))->assertForbidden();
        $this->actingAs($pemilik)->patchJson(route('admin.pesanan.walk-in', $this->pesanan))->assertForbidden();

        $this->assertSame(Pesanan::STATUS_DITERIMA, $this->pesanan->fresh()->status);
    }
}
