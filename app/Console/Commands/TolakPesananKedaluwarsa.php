<?php

namespace App\Console\Commands;

use App\Models\Pesanan;
use App\Services\PesananService;
use App\Support\WaktuBisnis;
use Illuminate\Console\Command;

/**
 * Tolak otomatis pesanan `menunggu` yang jendela slotnya sudah berakhir,
 * agar antrean tidak menumpuk pesanan yang tidak mungkin dilayani.
 *
 * Idempoten: pesanan yang sudah ditolak tidak diproses ulang.
 */
class TolakPesananKedaluwarsa extends Command
{
    protected $signature = 'pesanan:kedaluwarsa {--dry-run : Tampilkan kandidat tanpa mengubah data}';

    protected $description = 'Tolak otomatis pesanan menunggu yang jadwal slotnya sudah berakhir';

    public function handle(PesananService $pesananService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $jumlah = 0;

        // Saring kasar per tanggal di database; ketepatan jam dicek ulang di
        // dalam transaksi berkunci oleh PesananService.
        Pesanan::with('slot')
            ->where('status', Pesanan::STATUS_MENUNGGU)
            ->whereHas('slot', fn ($q) => $q->whereDate('tanggal', '<=', WaktuBisnis::hariIni()->toDateString()))
            ->chunkById(200, function ($daftar) use ($pesananService, $dryRun, &$jumlah) {
                foreach ($daftar as $pesanan) {
                    if (! $pesanan->slotSudahBerakhir()) {
                        continue;
                    }

                    if ($dryRun) {
                        $this->line("Kandidat: {$pesanan->kode_pesanan}");
                        $jumlah++;

                        continue;
                    }

                    if ($pesananService->tolakKedaluwarsa($pesanan)) {
                        $jumlah++;
                    }
                }
            }, 'id_pesanan');

        $this->info(($dryRun ? 'Kandidat kedaluwarsa: ' : 'Pesanan ditolak otomatis: ').$jumlah);

        return self::SUCCESS;
    }
}
