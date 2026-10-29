<?php

namespace Tests\Feature\Admin;

use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Satu mekanik tidak boleh memegang dua mobil pada waktu yang sama.
 */
class MekanikPenugasanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pelanggan $pelanggan;

    private Mekanik $andi;

    private Mekanik $budi;

    private SlotJadwal $slot;

    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $this->andi = Mekanik::create(['nama' => 'Andi Wijaya', 'spesialis' => 'mesin', 'aktif' => true]);
        $this->budi = Mekanik::create(['nama' => 'Budi Santoso', 'spesialis' => 'rem', 'aktif' => true]);
        $this->slot = $this->slotBesok('09:00', '11:00');
    }

    private function slotBesok(string $mulai, string $selesai): SlotJadwal
    {
        return SlotJadwal::create([
            'tanggal' => today()->addDay()->toDateString(),
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'kapasitas' => 2,
            'terisi' => 0,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
    }

    private function pesanan(string $status, ?int $idSlot, ?Mekanik $mekanik = null): Pesanan
    {
        $this->nomor++;
        $mobil = Mobil::create([
            'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'plat_nomor' => "N {$this->nomor}000 AB",
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);
        $pesanan = Pesanan::create([
            'kode_pesanan' => sprintf('PMM-20261101-%03d', $this->nomor),
            'id_pelanggan' => $this->pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $idSlot,
            'keluhan' => 'Mesin bergetar saat idling',
            'status' => $status,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);
        $layanan = JenisLayanan::firstOrCreate(
            ['nama_layanan' => 'Ganti Oli Mesin'],
            ['harga_jasa' => 150000, 'estimasi_menit' => 45],
        );
        $pesanan->detailLayanan()->create([
            'id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'harga_jasa' => 150000, 'subtotal' => 150000,
        ]);

        if ($mekanik !== null) {
            $pesanan->pengerjaan()->create([
                'id_mekanik' => $mekanik->id_mekanik,
                'dicatat_oleh' => $this->admin->id_user,
            ]);
        }

        return $pesanan;
    }

    public function test_mekanik_yang_sudah_bertugas_di_slot_sama_ditolak_saat_terima(): void
    {
        $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slot->id_slot, $this->andi);
        $baru = $this->pesanan(Pesanan::STATUS_MENUNGGU, $this->slot->id_slot);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$baru->id_pesanan}/terima", ['id_mekanik' => $this->andi->id_mekanik])
            ->assertStatus(422)
            ->assertJsonValidationErrors('id_mekanik');

        $this->assertSame(Pesanan::STATUS_MENUNGGU, $baru->fresh()->status);
    }

    public function test_mekanik_lain_di_slot_sama_boleh_ditugaskan(): void
    {
        $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slot->id_slot, $this->andi);
        $baru = $this->pesanan(Pesanan::STATUS_MENUNGGU, $this->slot->id_slot);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$baru->id_pesanan}/terima", ['id_mekanik' => $this->budi->id_mekanik])
            ->assertOk();
    }

    public function test_mekanik_boleh_menerima_pesanan_di_slot_lain(): void
    {
        $this->pesanan(Pesanan::STATUS_DITERIMA, $this->slot->id_slot, $this->andi);
        $slotLain = $this->slotBesok('13:00', '15:00');
        $baru = $this->pesanan(Pesanan::STATUS_MENUNGGU, $slotLain->id_slot);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$baru->id_pesanan}/terima", ['id_mekanik' => $this->andi->id_mekanik])
            ->assertOk();
    }

    public function test_mekanik_yang_sedang_mengerjakan_mobil_lain_tidak_bisa_mulai_lagi(): void
    {
        $this->pesanan(Pesanan::STATUS_DIKERJAKAN, null, $this->andi);
        $kedua = $this->pesanan(Pesanan::STATUS_DITERIMA, null, $this->andi);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.kerjakan', $kedua))
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $pesan) => str_contains($pesan, 'Andi Wijaya'));

        $this->assertSame(Pesanan::STATUS_DITERIMA, $kedua->fresh()->status);
    }

    public function test_mekanik_bisa_mulai_setelah_pekerjaan_sebelumnya_selesai(): void
    {
        $pertama = $this->pesanan(Pesanan::STATUS_DIKERJAKAN, null, $this->andi);
        $kedua = $this->pesanan(Pesanan::STATUS_DITERIMA, null, $this->andi);
        $pertama->update(['status' => Pesanan::STATUS_SELESAI]);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.pesanan.kerjakan', $kedua))
            ->assertOk();
    }
}
