<?php

namespace App\Console\Commands;

use App\Models\Pesanan;
use App\Services\PesananService;
use App\Support\WaktuBisnis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PantauKedatangan extends Command
{
    protected $signature = 'pesanan:kedatangan';

    protected $description = 'Ingatkan jadwal dan batalkan pesanan yang tidak datang';

    public function handle(PesananService $service): int
    {
        Pesanan::with('slot')
            ->where('status', Pesanan::STATUS_DITERIMA)
            ->whereNull('datang_at')
            ->whereHas('slot', fn ($query) => $query->whereDate('tanggal', '<=', WaktuBisnis::hariIni()->addDay()->toDateString()))
            ->chunkById(200, function ($daftar) use ($service): void {
                foreach ($daftar as $pesanan) {
                    if ($pesanan->slotSudahBerakhir()) {
                        $service->tandaiTidakDatang($pesanan, null);

                        continue;
                    }

                    $mulai = $pesanan->waktuMulaiSlot();
                    $sekarang = WaktuBisnis::sekarang();
                    if ($mulai->isFuture() && $sekarang->greaterThanOrEqualTo($mulai->copy()->subDay())) {
                        $this->ingatkan($pesanan, 'pengingat_hari_at');
                    }
                    if ($mulai->isFuture() && $sekarang->greaterThanOrEqualTo($mulai->copy()->subHour())) {
                        $this->ingatkan($pesanan, 'pengingat_jam_at');
                    }
                }
            }, 'id_pesanan');

        return self::SUCCESS;
    }

    private function ingatkan(Pesanan $pesanan, string $kolom): void
    {
        DB::transaction(function () use ($pesanan, $kolom): void {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();
            if ($segar->status !== Pesanan::STATUS_DITERIMA || $segar->datang_at !== null || $segar->{$kolom} !== null) {
                return;
            }
            $segar->forceFill([$kolom => now()])->save();
            $segar->notifikasi()->create([
                'judul' => 'Pengingat Jadwal Servis',
                'pesan' => "Jadwal servis {$segar->kode_pesanan} akan segera dimulai.",
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);
        });
    }
}
