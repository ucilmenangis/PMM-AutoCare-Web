<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Waktu bisnis bengkel (Asia/Jakarta).
 *
 * Timezone aplikasi sengaja tetap UTC (konvensi penyimpanan Laravel), tetapi
 * SEMUA keputusan bisnis — gate slot, "hari ini", rentang laporan — harus
 * memakai kalender Jakarta. Memakai `today()` polos akan salah antara pukul
 * 00:00–07:00 WIB, karena UTC masih menunjuk hari kemarin (PRD § 9).
 *
 * Kelas ini satu-satunya sumber waktu bisnis; jangan menulis
 * `Carbon::now('Asia/Jakarta')` tersebar di dalam aplikasi.
 */
class WaktuBisnis
{
    /**
     * Nama timezone bisnis dari konfigurasi.
     */
    public static function timezone(): string
    {
        return config('app.business_timezone', 'Asia/Jakarta');
    }

    /**
     * Waktu bisnis sekarang.
     */
    public static function sekarang(): Carbon
    {
        return Carbon::now(self::timezone());
    }

    /**
     * Awal hari bisnis hari ini (00:00 WIB).
     */
    public static function hariIni(): Carbon
    {
        return self::sekarang()->startOfDay();
    }

    /**
     * Tanggal bisnis hari ini sebagai string `Y-m-d`.
     */
    public static function tanggalHariIni(): string
    {
        return self::hariIni()->toDateString();
    }

    /**
     * Apakah sebuah tanggal (string `Y-m-d` atau Carbon) berada di masa lampau
     * menurut kalender bisnis.
     */
    public static function sudahLewat(string|Carbon $tanggal): bool
    {
        $nilai = $tanggal instanceof Carbon
            ? $tanggal->copy()->timezone(self::timezone())->startOfDay()
            : Carbon::parse($tanggal, self::timezone())->startOfDay();

        return $nilai->lessThan(self::hariIni());
    }

    /**
     * Gabungkan tanggal + jam menjadi satu waktu bisnis.
     *
     * Dipakai gate slot: aturan PRD § 9 no.1 membandingkan "waktu mulai
     * GABUNGAN", bukan tanggal saja.
     */
    public static function gabung(string|Carbon $tanggal, string $jam): Carbon
    {
        $tanggalString = $tanggal instanceof Carbon
            ? $tanggal->copy()->timezone(self::timezone())->toDateString()
            : Carbon::parse($tanggal, self::timezone())->toDateString();

        return Carbon::parse($tanggalString.' '.$jam, self::timezone());
    }
}
