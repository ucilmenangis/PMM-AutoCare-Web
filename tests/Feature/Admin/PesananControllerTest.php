<?php

namespace Tests\Feature\Admin;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PesananControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_penolakan_pesanan_non_pending_tidak_mengurangi_kuota(): void
    {
        $admin = User::factory()->admin()->create();
        $pelanggan = User::factory()->pelanggan()->create()->pelanggan;
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => 'N 1234 AB',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2018,
        ]);
        $slot = SlotJadwal::create([
            'tanggal' => '2026-09-24',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'kapasitas' => 1,
            'terisi' => 1,
            'status' => SlotJadwal::STATUS_DIBUKA,
        ]);
        $pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-20260923-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $slot->id_slot,
            'keluhan' => 'Mesin bergetar',
            'status' => Pesanan::STATUS_DITERIMA,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'waktu_pesan' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson("/admin/pesanan/{$pesanan->id_pesanan}/tolak", [
                'keterangan' => 'Pesanan sudah diterima admin.',
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('tb_pesanan', [
            'id_pesanan' => $pesanan->id_pesanan,
            'status' => Pesanan::STATUS_DITERIMA,
        ]);
        $this->assertDatabaseHas('tb_slot_jadwal', [
            'id_slot' => $slot->id_slot,
            'terisi' => 1,
        ]);
    }
}
