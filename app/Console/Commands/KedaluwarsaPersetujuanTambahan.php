<?php

namespace App\Console\Commands;

use App\Models\DetailLayanan;
use App\Models\DetailSparepart;
use App\Services\PersetujuanTambahanService;
use Illuminate\Console\Command;

/**
 * Estimasi awal dan item tambahan yang belum dijawab: kirim pengingat sekali,
 * lalu tolak otomatis; estimasi yang habis membatalkan pesanannya.
 */
class KedaluwarsaPersetujuanTambahan extends Command
{
    protected $signature = 'persetujuan:kedaluwarsa';

    protected $description = 'Ingatkan lalu tolak otomatis estimasi awal dan jasa/sparepart tambahan yang tidak dijawab';

    public function handle(PersetujuanTambahanService $persetujuan): int
    {
        $diingatkan = 0;
        $ditolak = 0;

        foreach ([DetailLayanan::class, DetailSparepart::class] as $model) {
            $model::query()->menunggu()->chunkById(200, function ($daftar) use ($persetujuan, &$diingatkan, &$ditolak) {
                foreach ($daftar as $detail) {
                    if ($detail->lewatBatasJawab()) {
                        $ditolak += (int) $persetujuan->tolakOtomatis($detail);
                    } elseif ($detail->diingatkan_at === null && $detail->sudahWaktunyaDiingatkan()) {
                        $diingatkan += (int) $persetujuan->ingatkan($detail);
                    }
                }
            }, 'id_detail');
        }

        $this->info("Pengingat dikirim: {$diingatkan}. Ditolak otomatis: {$ditolak}.");

        return self::SUCCESS;
    }
}
