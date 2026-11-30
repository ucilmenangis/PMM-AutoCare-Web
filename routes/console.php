<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Materialisasi peristiwa deadline; idempoten lewat dedupe_key dan
 * `withoutOverlapping` mencegah dua proses berjalan bersamaan.
 */
Schedule::command('deadline:pantau')->everyMinute()->withoutOverlapping();

/*
 * Pesanan menunggu yang slotnya sudah berakhir ditolak otomatis; tombol
 * Terima juga menolak slot lewat, jadi jeda antar putaran tidak membuka celah.
 */
Schedule::command('pesanan:kedaluwarsa')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('pesanan:kedatangan')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('pesanan:biaya-inap')->hourly()->withoutOverlapping();

/*
 * Estimasi awal (24 jam) dan tambahan saat dikerjakan (2 jam): pengingat sekali,
 * lalu otomatis ditolak; estimasi yang habis membatalkan pesanan.
 */
Schedule::command('persetujuan:kedaluwarsa')->everyFiveMinutes()->withoutOverlapping();

/*
 * Slot hari ini dan besok dibuat otomatis tiap 00:00 WIB dari template dan jam
 * buka/tutup; slot yang sudah ada dilewati, admin tidak membuat slot manual.
 */
Schedule::command('slot:buat-otomatis --hari=2')
    ->dailyAt('00:00')
    ->timezone(config('app.business_timezone'))
    ->withoutOverlapping();

/*
 * Token aplikasi yang sudah lewat 30 hari dihapus dari database tiap hari.
 */
Schedule::command('sanctum:prune-expired --hours=24')->daily();

/*
 * Kode verifikasi email yang kedaluwarsa/terpakai lebih dari sehari dibuang
 * agar tb_otp_email tidak menumpuk (PRD_VERIFIKASI_OTP_EMAIL.md § 5).
 */
Schedule::command('otp:bersihkan')->daily();
