<?php

namespace App\Console\Commands;

use App\Models\DetailSparepart;
use App\Services\SparepartService;
use Illuminate\Console\Command;

/**
 * Persetujuan sparepart yang belum dijawab: kirim pengingat sekali, lalu tolak
 * otomatis setelah batas waktu. Idempoten, aman dijalankan berulang.
 */
class KedaluwarsaPersetujuanSparepart extends Command
{
    protected $signature = 'sparepart:kedaluwarsa';

    protected $description = 'Ingatkan lalu tolak otomatis sparepart tambahan yang tidak dijawab pelanggan';

    public function handle(SparepartService $sparepartService): int
    {
        $diingatkan = 0;
        $ditolak = 0;
        $batasPengingat = now()->subMinutes(config('app.persetujuan_pengingat_menit'));

        DetailSparepart::where('status_persetujuan', DetailSparepart::PERSETUJUAN_MENUNGGU)
            ->chunkById(200, function ($daftar) use ($sparepartService, $batasPengingat, &$diingatkan, &$ditolak) {
                foreach ($daftar as $detail) {
                    if ($detail->lewatBatasJawab()) {
                        $ditolak += (int) $sparepartService->tolakOtomatis($detail);
                    } elseif ($detail->diingatkan_at === null && $detail->created_at->lessThanOrEqualTo($batasPengingat)) {
                        $diingatkan += (int) $sparepartService->ingatkanPersetujuan($detail);
                    }
                }
            }, 'id_detail');

        $this->info("Pengingat dikirim: {$diingatkan}. Ditolak otomatis: {$ditolak}.");

        return self::SUCCESS;
    }
}
