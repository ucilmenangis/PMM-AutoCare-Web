<?php

namespace Tests\Feature\Api\V1;

use App\Models\Mekanik;
use App\Models\MetodeBayar;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_pemilik_dapat_login_dan_menerima_role(): void
    {
        User::factory()->pemilik()->create([
            'name' => 'Pemilik PMM',
            'email' => 'pemilik@example.com',
            'password' => 'rahasia123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'pemilik@example.com',
            'password' => 'rahasia123',
        ])->assertOk()
            ->assertJsonPath('data.user.name', 'Pemilik PMM')
            ->assertJsonPath('data.user.role', User::ROLE_PEMILIK)
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email', 'role', 'no_hp']]]);
    }

    public function test_owner_reports_use_filters_and_real_aggregates(): void
    {
        [$owner, $order, $transfer, $cash] = $this->reportFixtures();

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/transactions?start=2026-09-10&end=2026-09-10')
            ->assertOk()
            ->assertJsonPath('data.period.start', '2026-09-10')
            ->assertJsonPath('data.summary.total_orders', 1)
            ->assertJsonPath('data.summary.total_amount', 125000)
            ->assertJsonPath('data.summary.completed_orders', 1)
            ->assertJsonPath('data.daily.0.date', '2026-09-10')
            ->assertJsonPath('data.daily.0.orders', 1);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/productivity?start=2026-09-10&end=2026-09-10')
            ->assertOk()
            ->assertJsonPath('data.summary.total_jobs', 1)
            ->assertJsonPath('data.summary.completed_jobs', 1)
            ->assertJsonPath('data.daily.0.jobs', 1);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/non-cash-ratio?start=2026-09-10&end=2026-09-10')
            ->assertOk()
            ->assertJsonPath('data.summary.total_transactions', 1)
            ->assertJsonPath('data.summary.non_cash_transactions', 1)
            ->assertJsonPath('data.summary.non_cash_ratio', 100)
            ->assertJsonPath('data.summary.by_type.transfer', 1)
            ->assertJsonPath('data.daily.0.non_cash_ratio', 100);

        $this->assertDatabaseHas('tb_pesanan', ['id_pesanan' => $order->id_pesanan]);
        $this->assertDatabaseHas('tb_metode_bayar', ['id_metode' => $transfer->id_metode]);
        $this->assertDatabaseHas('tb_metode_bayar', ['id_metode' => $cash->id_metode]);
    }

    public function test_only_admin_and_pemilik_can_access_reports(): void
    {
        [$owner] = $this->reportFixtures();
        $customer = User::factory()->pelanggan()->create();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/reports/transactions')
            ->assertStatus(403)
            ->assertJsonPath('data.kode', 'FORBIDDEN');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/reports/transactions')
            ->assertOk();

        $this->assertNotNull($owner->fresh());
    }

    public function test_report_date_filters_are_validated(): void
    {
        [$owner] = $this->reportFixtures();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/transactions?start=2026-09-11&end=2026-09-10')
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'UNPROCESSABLE_CONTENT')
            ->assertJsonStructure(['data' => ['errors' => ['end']]]);
    }

    public function test_report_range_allows_366_inclusive_business_dates_and_rejects_367(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-30 12:00:00', 'UTC'));
        [$owner] = $this->reportFixtures();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/transactions?start=2025-09-30&end=2026-09-30')
            ->assertOk();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/transactions?start=2025-09-29&end=2026-09-30')
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['end']]]);
    }

    public function test_report_rejects_future_effective_dates_including_omitted_end(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-30 12:00:00', 'UTC'));
        [$owner] = $this->reportFixtures();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/transactions?start=2026-10-01')
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['start']]]);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/transactions?end=2026-10-01')
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['end']]]);
    }

    public function test_omitted_start_uses_month_boundary_and_rejects_earlier_end(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-30 12:00:00', 'UTC'));
        [$owner] = $this->reportFixtures();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/transactions?end=2026-09-01')
            ->assertOk()
            ->assertJsonPath('data.period.start', '2026-09-01')
            ->assertJsonPath('data.period.end', '2026-09-01');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/transactions?end=2026-08-31')
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['end']]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pendapatan_hanya_dari_pesanan_selesai(): void
    {
        [$owner, $order] = $this->reportFixtures();

        foreach ([Pesanan::STATUS_DITOLAK, Pesanan::STATUS_DIBATALKAN, Pesanan::STATUS_MENUNGGU] as $i => $status) {
            Pesanan::create([
                'kode_pesanan' => 'PMM-20260910-00'.($i + 2),
                'id_pelanggan' => $order->id_pelanggan,
                'id_mobil' => $order->id_mobil,
                'status' => $status,
                'kanal_pesan' => Pesanan::KANAL_MOBILE,
                'total_biaya' => 500000,
                'keluhan' => 'Tidak jadi diservis',
                'waktu_pesan' => '2026-09-10 11:00:00',
            ]);
        }

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/transactions?start=2026-09-10&end=2026-09-10')
            ->assertOk()
            ->assertJsonPath('data.summary.total_orders', 4)
            ->assertJsonPath('data.summary.total_amount', 125000)
            ->assertJsonPath('data.summary.cancelled_orders', 2)
            ->assertJsonPath('data.daily.0.amount', 125000);
    }

    public function test_pendapatan_mengikuti_tanggal_bayar_bukan_tanggal_pesan(): void
    {
        [$owner, $order] = $this->reportFixtures();
        $order->pembayaran()->update(['waktu_bayar' => '2026-09-12 03:00:00']);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/transactions?start=2026-09-10&end=2026-09-10')
            ->assertOk()
            ->assertJsonPath('data.summary.total_orders', 1)
            ->assertJsonPath('data.summary.total_amount', 0);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/transactions?start=2026-09-12&end=2026-09-12')
            ->assertOk()
            ->assertJsonPath('data.summary.total_orders', 0)
            ->assertJsonPath('data.summary.total_amount', 125000)
            ->assertJsonPath('data.daily.0.amount', 125000);
    }

    public function test_pesanan_selesai_yang_belum_dibayar_bukan_pendapatan(): void
    {
        [$owner, $order] = $this->reportFixtures();
        $order->pembayaran()->delete();

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/transactions?start=2026-09-10&end=2026-09-10')
            ->assertOk()
            ->assertJsonPath('data.summary.completed_orders', 1)
            ->assertJsonPath('data.summary.total_amount', 0);
    }

    public function test_produktivitas_menghitung_pesanan_bukan_jumlah_mekanik(): void
    {
        [$owner, $order] = $this->reportFixtures();
        foreach (['Mekanik Dua', 'Mekanik Tiga'] as $nama) {
            Pengerjaan::create([
                'id_pesanan' => $order->id_pesanan,
                'id_mekanik' => Mekanik::create(['nama' => $nama, 'spesialis' => 'Mesin'])->id_mekanik,
                'peran' => Pengerjaan::PERAN_PEMBANTU,
                'waktu_mulai' => '2026-09-10 11:30:00',
            ]);
        }

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/productivity?start=2026-09-10&end=2026-09-10')
            ->assertOk()
            ->assertJsonPath('data.summary.total_jobs', 1)
            ->assertJsonPath('data.summary.completed_jobs', 1)
            ->assertJsonPath('data.daily.0.jobs', 1);
    }

    /**
     * @return array{0: User, 1: Pesanan, 2: MetodeBayar, 3: MetodeBayar}
     */
    private function reportFixtures(): array
    {
        $owner = User::factory()->pemilik()->create();
        $customer = User::factory()->pelanggan()->create();
        $pelanggan = Pelanggan::query()->where('id_user', $customer->id_user)->firstOrFail();
        $mobil = Mobil::create([
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'plat_nomor' => 'B 1234 PMM',
            'merk' => 'Toyota',
            'tipe' => 'Avanza',
            'tahun' => 2020,
        ]);
        $mechanic = Mekanik::create([
            'nama' => 'Mekanik Satu',
            'spesialis' => 'Mesin',
        ]);
        $transfer = MetodeBayar::create(['nama_metode' => 'Transfer Bank', 'jenis' => 'transfer']);
        $cash = MetodeBayar::create(['nama_metode' => 'Tunai', 'jenis' => 'tunai']);
        $order = Pesanan::create([
            'kode_pesanan' => 'PMM-20260910-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'status' => Pesanan::STATUS_SELESAI,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 125000,
            'keluhan' => 'Mesin bergetar',
            'waktu_pesan' => '2026-09-10 10:00:00',
        ]);
        Pesanan::create([
            'kode_pesanan' => 'PMM-20260911-001',
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'status' => Pesanan::STATUS_DIKERJAKAN,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 200000,
            'keluhan' => 'Rem berbunyi',
            'waktu_pesan' => '2026-09-11 10:00:00',
        ]);
        Pengerjaan::create([
            'id_pesanan' => $order->id_pesanan,
            'id_mekanik' => $mechanic->id_mekanik,
            'waktu_mulai' => '2026-09-10 11:00:00',
            'waktu_selesai' => '2026-09-10 12:00:00',
        ]);
        Pembayaran::create([
            'id_pesanan' => $order->id_pesanan,
            'id_metode' => $transfer->id_metode,
            'jumlah' => 125000,
            'status_bayar' => Pembayaran::STATUS_LUNAS,
            'waktu_bayar' => '2026-09-10 12:00:00',
        ]);

        return [$owner, $order, $transfer, $cash];
    }
}
