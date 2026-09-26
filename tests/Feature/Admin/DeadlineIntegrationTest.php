<?php

namespace Tests\Feature\Admin;

use App\Models\Mobil;
use App\Models\Mekanik;
use App\Models\Pesanan;
use App\Models\User;
use App\Services\DeadlineService;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeadlineIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_reschedule_route_interprets_datetime_local_as_wib_and_persists_utc(): void
    {
        [$admin, $pesanan] = $this->pesananDenganDeadline();
        $targetLokal = WaktuBisnis::sekarang()->addDays(2)->setTime(10, 0);

        $this->actingAs($admin)
            ->get(route('admin.pesanan.show', $pesanan))
            ->assertOk()
            ->assertSee(
                '<form id="form-reschedule" action="'.route('admin.pesanan.reschedule', $pesanan).'" method="post"',
                false,
            );

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.reschedule', $pesanan), [
                'target_selesai_at' => $targetLokal->format('Y-m-d\TH:i'),
                'red_threshold_minutes' => 30,
                'alasan' => 'Sparepart kompatibel belum tiba.',
                'expected_deadline_version' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(
            $targetLokal->utc()->format('Y-m-d H:i:s'),
            $pesanan->fresh()->target_selesai_at->utc()->format('Y-m-d H:i:s'),
        );
    }

    public function test_admin_can_accept_valid_order_and_assign_active_mechanic(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->pelanggan()->create();
        $mekanik = Mekanik::create([
            'nama' => 'Mekanik Valid',
            'spesialis' => 'Mesin',
            'no_hp' => '081234567890',
            'aktif' => true,
        ]);
        $mobil = Mobil::create([
            'id_pelanggan' => $customer->pelanggan->id_pelanggan,
            'plat_nomor' => 'B 4321 PMM',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2020,
        ]);
        $pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-ACCEPT-001',
            'id_pelanggan' => $customer->pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'status' => Pesanan::STATUS_MENUNGGU,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'keluhan' => 'Accept contract',
            'waktu_pesan' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.pesanan.terima', $pesanan), [
                'id_mekanik' => $mekanik->id_mekanik,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('tb_pesanan', [
            'id_pesanan' => $pesanan->id_pesanan,
            'status' => Pesanan::STATUS_DITERIMA,
        ]);
        $this->assertDatabaseHas('tb_pengerjaan', [
            'id_pesanan' => $pesanan->id_pesanan,
            'id_mekanik' => $mekanik->id_mekanik,
            'dicatat_oleh' => $admin->id_user,
        ]);
        $this->assertDatabaseHas('tb_riwayat_status', [
            'id_pesanan' => $pesanan->id_pesanan,
            'status' => Pesanan::STATUS_DITERIMA,
            'diubah_oleh' => $admin->id_user,
        ]);
    }

    public function test_dashboard_counts_timestamps_by_wib_business_day(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->pelanggan()->create();
        $mobil = Mobil::create([
            'id_pelanggan' => $customer->pelanggan->id_pelanggan,
            'plat_nomor' => 'B 4321 PMM',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2020,
        ]);
        $hariIni = WaktuBisnis::hariIni();

        foreach ([
            $hariIni->copy()->setTime(0, 30),
            $hariIni->copy()->setTime(23, 30),
            $hariIni->copy()->addDay()->setTime(0, 30),
        ] as $index => $waktu) {
            Pesanan::create([
                'kode_pesanan' => sprintf('PMM-%s-%03d', $waktu->format('Ymd'), $index + 1),
                'id_pelanggan' => $customer->pelanggan->id_pelanggan,
                'id_mobil' => $mobil->id_mobil,
                'status' => Pesanan::STATUS_MENUNGGU,
                'kanal_pesan' => Pesanan::KANAL_MOBILE,
                'total_biaya' => 0,
                'keluhan' => 'Dashboard timezone boundary',
                'waktu_pesan' => $waktu->utc()->format('Y-m-d H:i:s'),
            ]);
        }

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('ringkasan')['total_booking_hari_ini']);
    }

    /**
     * @return array{0: User, 1: Pesanan}
     */
    private function pesananDenganDeadline(): array
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->pelanggan()->create();
        $mobil = Mobil::create([
            'id_pelanggan' => $customer->pelanggan->id_pelanggan,
            'plat_nomor' => 'B 1234 PMM',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2020,
        ]);
        $pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-'.now()->format('YmdHis'),
            'id_pelanggan' => $customer->pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'status' => Pesanan::STATUS_DITERIMA,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'keluhan' => 'Deadline integration',
            'waktu_pesan' => now()->subHour(),
        ]);

        app(DeadlineService::class)->setDeadline(
            pesanan: $pesanan,
            target: Carbon::now('UTC')->addDays(1),
            threshold: 30,
            idUser: $admin->id_user,
        );

        return [$admin, $pesanan->fresh()];
    }
}
