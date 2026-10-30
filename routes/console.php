<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Materialisasi peristiwa deadline (PRD fitur deadline § 6.3).
 *
 * Idempoten lewat dedupe_key, jadi aman dijalankan tiap menit.
 * `withoutOverlapping` mencegah dua proses berjalan bersamaan bila
 * satu putaran memakan waktu lebih dari satu menit.
 */
Schedule::command('deadline:pantau')->everyMinute()->withoutOverlapping();

/*
 * Pesanan menunggu yang jadwal slotnya sudah berakhir ditolak otomatis.
 * Tombol Terima juga menolak slot yang lewat, sehingga jeda antar putaran
 * tidak membuka celah.
 */
Schedule::command('pesanan:kedaluwarsa')->everyFifteenMinutes()->withoutOverlapping();

/*
 * Sparepart tambahan yang belum dijawab pelanggan: pengingat sekali, lalu
 * otomatis ditolak setelah batas waktu (config app.persetujuan_batas_menit).
 */
Schedule::command('sparepart:kedaluwarsa')->everyFiveMinutes()->withoutOverlapping();

/*
 * Slot HARI INI dibuka otomatis tiap tengah malam waktu bisnis (00:00 WIB):
 * jam dibuat dari jumlah + durasi template (config app.template_slot_harian /
 * app.template_slot_durasi), dirunut dari jam_buka sampai jam_tutup dengan
 * kuota penuh. Hanya hari yang sedang berjalan yang digenerate — jadwal
 * tidak menumpuk ke depan. Admin tidak membuat slot manual, hanya mengedit
 * kuota/waktu & menutup slot bila ada pengecualian.
 */
Schedule::command('slot:buat-otomatis')
    ->dailyAt('00:00')
    ->timezone(config('app.business_timezone'))
    ->withoutOverlapping();
