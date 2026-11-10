<?php

namespace App\Console\Commands;

use App\Models\DetailLayanan;
use App\Models\DetailSparepart;
use App\Services\PersetujuanTambahanService;
use Illuminate\Console\Command;

/**
 * Jasa dan sparepart tambahan yang belum dijawab: kirim pengingat sekali, lalu tolak
 * otomatis setelah batas waktu; idempoten dan aman dijalankan berulang.
 */
class KedaluwarsaPersetujuanTambahan extends Command
{
    protected $signature = 'persetujuan:kedaluwarsa';

    protected $description = 'Ingatkan lalu tolak otomatis jasa dan sparepart tambahan yang tidak dijawab pelanggan';

    public function handle(PersetujuanTambahanService $persetujuan): int
    {
        $diingatkan = 0;
        $ditolak = 0;
        $batasPengingat = now()->subMinutes(config('app.persetujuan_pengingat_menit'));

        foreach ([DetailLayanan::class, DetailSparepart::class] as $model) {
            $model::query()->menunggu()->chunkById(200, function ($daftar) use ($persetujuan, $batasPengingat, &$diingatkan, &$ditolak) {
                foreach ($daftar as $detail) {
                    if ($detail->lewatBatasJawab()) {
                        $ditolak += (int) $persetujuan->tolakOtomatis($detail);
                    } elseif ($detail->diingatkan_at === null && $detail->created_at->lessThanOrEqualTo($batasPengingat)) {
                        $diingatkan += (int) $persetujuan->ingatkan($detail);
                    }
                }
            }, 'id_detail');
        }

        $this->info("Pengingat dikirim: {$diingatkan}. Ditolak otomatis: {$ditolak}.");

        return self::SUCCESS;
    }
}
