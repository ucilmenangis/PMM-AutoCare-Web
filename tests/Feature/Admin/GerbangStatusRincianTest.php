<?php

namespace Tests\Feature\Admin;

use App\Models\DetailSparepart;
use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\Sparepart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Gerbang status untuk mengubah rincian pesanan (layanan & sparepart).
 *
 * Keputusan produk: rincian boleh diubah saat `menunggu`, `diterima`, dan
 * `dikerjakan` — supaya admin dapat menyiapkan estimasi biaya sebelum
 * memutuskan terima/tolak. Status terminal (selesai/ditolak/dibatalkan)
 * tetap tertutup.
 */
class GerbangStatusRincianTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pesanan $pesanan;

    private Sparepart $sparepart;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();

        $pelanggan = User::factory()->pelanggan()->create(['email' => 'budi@example.com'])->pelanggan;

        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);

        $slot = SlotJadwal::create([
            'tanggal' => today()->addDay()->toDateString(),
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'kapasitas' => 3,
            'terisi' => 1,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);

        $this->pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20260929-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $slot->id_slot,
            'keluhan' => 'Mesin bergetar saat idling.',
            'status' => Pesanan::STATUS_MENUNGGU,
            'total_biaya' => 0,
            'waktu_pesan' => now()->subHour(),
        ]);

        $this->sparepart = Sparepart::create([
            'nama' => 'Oli Mesin 5W-30',
            'satuan' => 'liter',
            'harga' => 85000,
            'stok' => 20,
            'stok_minimal' => 5,
        ]);
    }

    // ==================================================================
    // Status yang DIIZINKAN
    // ==================================================================

    /**
     * @return array<string, array{0: string}>
     */
    public static function statusDiizinkan(): array
    {
        return [
            'menunggu' => [Pesanan::STATUS_MENUNGGU],
            'diterima' => [Pesanan::STATUS_DITERIMA],
            'dikerjakan' => [Pesanan::STATUS_DIKERJAKAN],
        ];
    }

    #[DataProvider('statusDiizinkan')]
    public function test_sparepart_boleh_ditambah_pada_status_yang_diizinkan(string $status): void
    {
        $this->pesanan->update(['status' => $status, 'datang_at' => now()]);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart", [
                'id_sparepart' => $this->sparepart->id_sparepart,
                'jumlah' => 2,
                'alasan' => 'Oli sudah hitam dan di bawah batas minimum.',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('tb_detail_sparepart', [
            'id_pesanan' => $this->pesanan->id_pesanan,
            'id_sparepart' => $this->sparepart->id_sparepart,
            'jumlah' => 2,
        ]);
    }

    public function test_jumlah_sparepart_di_atas_batas_wajar_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart", [
                'id_sparepart' => $this->sparepart->id_sparepart,
                'jumlah' => Sparepart::JUMLAH_PAKAI_MAKS + 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('jumlah');

        $this->assertDatabaseCount('tb_detail_sparepart', 0);
    }

    #[DataProvider('statusDiizinkan')]
    public function test_sparepart_boleh_dihapus_pada_status_yang_diizinkan(string $status): void
    {
        $this->pesanan->update(['status' => $status]);

        $detail = DetailSparepart::create([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'id_sparepart' => $this->sparepart->id_sparepart,
            'jumlah' => 2,
            'harga' => 85000,
            'subtotal' => 170000,
        ]);

        $stokSebelum = $this->sparepart->stok;

        $this->actingAs($this->admin)
            ->deleteJson("/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart/{$detail->id_detail}")
            ->assertOk();

        $this->assertDatabaseMissing('tb_detail_sparepart', ['id_detail' => $detail->id_detail]);
        // Stok dikembalikan.
        $this->assertSame($stokSebelum + 2, $this->sparepart->fresh()->stok);
    }

    /**
     * Inti perubahan Fase 1: status `menunggu` kini diizinkan.
     */
    public function test_status_menunggu_diizinkan(): void
    {
        $this->assertSame(Pesanan::STATUS_MENUNGGU, $this->pesanan->status);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart", [
                'id_sparepart' => $this->sparepart->id_sparepart,
                'jumlah' => 1,
            ])
            ->assertOk();
    }

    /**
     * Halaman detail menampilkan form tambah saat status menunggu.
     */
    public function test_halaman_detail_menampilkan_form_saat_menunggu(): void
    {
        $this->actingAs($this->admin)
            ->get("/admin/pesanan/{$this->pesanan->id_pesanan}")
            ->assertOk()
            ->assertSee('id="form-catat-sparepart"', false);
    }

    // ==================================================================
    // Status TERMINAL — tetap tertutup
    // ==================================================================

    /**
     * @return array<string, array{0: string}>
     */
    public static function statusTerminal(): array
    {
        return [
            'selesai' => [Pesanan::STATUS_SELESAI],
            'ditolak' => [Pesanan::STATUS_DITOLAK],
            'dibatalkan' => [Pesanan::STATUS_DIBATALKAN],
        ];
    }

    #[DataProvider('statusTerminal')]
    public function test_sparepart_tidak_boleh_ditambah_pada_status_terminal(string $status): void
    {
        $this->pesanan->update(['status' => $status]);

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart", [
                'id_sparepart' => $this->sparepart->id_sparepart,
                'jumlah' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseCount('tb_detail_sparepart', 0);
        // Stok tidak boleh berkurang bila ditolak.
        $this->assertSame(20, $this->sparepart->fresh()->stok);
    }

    #[DataProvider('statusTerminal')]
    public function test_sparepart_tidak_boleh_dihapus_pada_status_terminal(string $status): void
    {
        $detail = DetailSparepart::create([
            'id_pesanan' => $this->pesanan->id_pesanan,
            'id_sparepart' => $this->sparepart->id_sparepart,
            'jumlah' => 1,
            'harga' => 85000,
            'subtotal' => 85000,
        ]);

        $this->pesanan->update(['status' => $status]);

        $this->actingAs($this->admin)
            ->deleteJson("/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart/{$detail->id_detail}")
            ->assertStatus(422);

        $this->assertDatabaseHas('tb_detail_sparepart', ['id_detail' => $detail->id_detail]);
    }

    /**
     * Halaman detail tidak menampilkan form tambah pada status terminal.
     */
    public function test_halaman_detail_menyembunyikan_form_saat_terminal(): void
    {
        $this->pesanan->update(['status' => Pesanan::STATUS_SELESAI]);

        $this->actingAs($this->admin)
            ->get("/admin/pesanan/{$this->pesanan->id_pesanan}")
            ->assertOk()
            ->assertDontSee('id="form-catat-sparepart"', false);
    }

    // ==================================================================
    // Invariant — kuota slot tidak tersentuh
    // ==================================================================

    /**
     * Membuka status `menunggu` tidak boleh mengubah kuota slot: slot hanya
     * berkurang saat booking dan dikembalikan saat tolak/batal.
     */
    public function test_ubah_rincian_tidak_menyentuh_kuota_slot(): void
    {
        $slot = SlotJadwal::find($this->pesanan->id_slot);
        $terisiSebelum = $slot->terisi;

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart", [
                'id_sparepart' => $this->sparepart->id_sparepart,
                'jumlah' => 3,
            ])
            ->assertOk();

        $this->actingAs($this->admin)
            ->postJson("/admin/pesanan/{$this->pesanan->id_pesanan}/sparepart", [
                'id_sparepart' => $this->sparepart->id_sparepart,
                'jumlah' => 1,
            ])
            ->assertOk();

        $this->assertSame($terisiSebelum, SlotJadwal::find($this->pesanan->id_slot)->terisi);
    }
}
