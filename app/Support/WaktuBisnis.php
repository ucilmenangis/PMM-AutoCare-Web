<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Waktu bisnis bengkel (Asia/Jakarta); timezone aplikasi tetap UTC, tetapi semua
 * keputusan bisnis memakai kalender Jakarta. Ini satu-satunya sumber waktu bisnis.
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
     * Gabungkan tanggal + jam menjadi satu waktu bisnis; gate slot membandingkan
     * "waktu mulai GABUNGAN", bukan tanggal saja.
     */
    public static function gabung(string|Carbon $tanggal, string $jam): Carbon
    {
        $tanggalString = $tanggal instanceof Carbon
            ? $tanggal->copy()->timezone(self::timezone())->toDateString()
            : Carbon::parse($tanggal, self::timezone())->toDateString();

        return Carbon::parse($tanggalString.' '.$jam, self::timezone());
    }

    /**
     * Parse datetime-local dari form admin web: tanpa offset, ditafsirkan dalam
     * timezone bisnis lalu dinormalkan sebelum disimpan.
     */
    public static function parseWebDateTime(string $value): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d\TH:i', $value, self::timezone())->utc();
    }

    /** Parse API datetime yang sudah membawa offset atau Z. */
    public static function parseApiDateTime(string $value): Carbon
    {
        return Carbon::parse($value)->utc();
    }

    /** Ubah timestamp UTC tersimpan ke timezone bisnis untuk tampilan web. */
    public static function tampil(Carbon $value): Carbon
    {
        return $value->copy()->setTimezone(self::timezone());
    }

    /**
     * Rentang [awal hari, awal hari berikutnya) dalam UTC untuk satu tanggal bisnis.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function utcBounds(string|Carbon $date): array
    {
        $day = $date instanceof Carbon
            ? $date->copy()->setTimezone(self::timezone())->startOfDay()
            : Carbon::createFromFormat('!Y-m-d', $date, self::timezone());

        return [$day->copy()->utc(), $day->copy()->addDay()->utc()];
    }
}
