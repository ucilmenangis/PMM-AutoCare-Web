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
 * Slot untuk hari ke depan dibuat otomatis dari template jam operasional,
 * sehingga admin cukup menutup atau mengedit slot bila ada pengecualian.
 */
Schedule::command('slot:buat-otomatis')
    ->dailyAt('00:05')
    ->timezone(config('app.business_timezone'))
    ->withoutOverlapping();
