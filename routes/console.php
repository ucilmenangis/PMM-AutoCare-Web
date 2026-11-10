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

/*
 * Jasa dan sparepart tambahan yang belum dijawab pelanggan: pengingat sekali, lalu
 * otomatis ditolak setelah batas waktu (config app.persetujuan_batas_menit).
 */
Schedule::command('persetujuan:kedaluwarsa')->everyFiveMinutes()->withoutOverlapping();

/*
 * Slot hari ini dibuat otomatis tiap 00:00 WIB dari template dan jam buka/
 * tutup; jadwal tidak menumpuk ke depan dan admin tidak membuat slot manual.
 */
Schedule::command('slot:buat-otomatis')
    ->dailyAt('00:00')
    ->timezone(config('app.business_timezone'))
    ->withoutOverlapping();

/*
 * Token aplikasi yang sudah lewat 30 hari dihapus dari database tiap hari.
 */
Schedule::command('sanctum:prune-expired --hours=24')->daily();
