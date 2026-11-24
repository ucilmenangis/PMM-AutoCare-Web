<?php

namespace App\Console\Commands;

use App\Services\KodeVerifikasiService;
use Illuminate\Console\Command;

/**
 * Buang kode yang kedaluwarsa dan kode terpakai lebih dari sehari agar tabel
 * tb_otp_email tidak menumpuk (PRD_VERIFIKASI_OTP_EMAIL.md § 5).
 */
class BersihkanKodeVerifikasi extends Command
{
    protected $signature = 'otp:bersihkan';

    protected $description = 'Hapus kode verifikasi yang kedaluwarsa dan terpakai lebih dari sehari';

    public function handle(KodeVerifikasiService $kodeVerifikasi): int
    {
        $dihapus = $kodeVerifikasi->bersihkanKedaluwarsa();

        $this->info("Kode verifikasi dibersihkan: {$dihapus}.");

        return self::SUCCESS;
    }
}
