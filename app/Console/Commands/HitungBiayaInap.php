<?php

namespace App\Console\Commands;

use App\Models\Pesanan;
use App\Services\BiayaInapService;
use Illuminate\Console\Command;

class HitungBiayaInap extends Command
{
    protected $signature = 'pesanan:biaya-inap';

    protected $description = 'Hitung biaya inap pesanan yang siap dicek';

    public function handle(BiayaInapService $service): int
    {
        Pesanan::where('status', Pesanan::STATUS_SIAP_DICEK)
            ->chunkById(200, function ($daftar) use ($service): void {
                foreach ($daftar as $pesanan) {
                    $service->perbarui($pesanan);
                }
            }, 'id_pesanan');

        return self::SUCCESS;
    }
}
