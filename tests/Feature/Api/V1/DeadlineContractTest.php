<?php

namespace Tests\Feature\Api\V1;

use App\Models\Mobil;
use App\Models\Pesanan;
use App\Models\User;
use App\Support\WaktuBisnis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeadlineContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_deadline_requires_explicit_datetime_offset(): void
    {
        [$admin, $pesanan] = $this->pesananDiterima();
        $target = WaktuBisnis::sekarang()->addDays(2)->setTime(10, 0);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/pesanan/{$pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => $target->format('Y-m-d\TH:i:s'),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('data.errors.target_selesai_at.0', 'Datetime API wajib menyertakan offset timezone atau akhiran Z.');
    }

    public function test_api_deadline_normalizes_wib_offset_to_utc(): void
    {
        [$admin, $pesanan] = $this->pesananDiterima();
        $target = WaktuBisnis::sekarang()->addDays(2)->setTime(10, 0);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/pesanan/{$pesanan->id_pesanan}/deadline", [
                'target_selesai_at' => $target->format('Y-m-d\TH:i:sP'),
                'red_threshold_minutes' => 30,
            ])
            ->assertCreated()
            ->assertJsonPath('data.target_selesai_at', $target->utc()->toIso8601ZuluString())
            ->assertJsonPath('data.timezone', 'Asia/Jakarta');

        $this->assertSame(
            $target->utc()->format('Y-m-d H:i:s'),
            $pesanan->fresh()->target_selesai_at->utc()->format('Y-m-d H:i:s'),
        );
    }
    public function test_customer_cannot_access_deadline_api(): void
    {
        [$admin, $pesanan] = $this->pesananDiterima();

        $this->actingAs($pesanan->pelanggan->user, 'sanctum')
            ->getJson("/api/v1/admin/pesanan/{$pesanan->id_pesanan}/deadline")
            ->assertForbidden()
            ->assertJsonPath('data.kode', 'FORBIDDEN');

        $this->assertNotNull($admin->fresh());
    }

    /**
     * @return array{0: User, 1: Pesanan}
     */
    private function pesananDiterima(): array
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->pelanggan()->create();
        $mobil = Mobil::create([
            'id_pelanggan' => $customer->pelanggan->id_pelanggan,
            'plat_nomor' => 'B 9876 PMM',
            'merk' => 'Honda',
            'tipe' => 'Brio',
            'tahun' => 2021,
        ]);
        $pesanan = Pesanan::create([
            'kode_pesanan' => 'PMM-'.now()->format('YmdHisv'),
            'id_pelanggan' => $customer->pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'status' => Pesanan::STATUS_DITERIMA,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => 0,
            'keluhan' => 'Deadline API contract',
            'waktu_pesan' => now()->subHour(),
        ]);

        return [$admin, $pesanan];
    }
}
