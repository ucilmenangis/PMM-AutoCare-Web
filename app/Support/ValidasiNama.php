<?php

namespace App\Support;

/**
 * Aturan validasi nama data master (mekanik, sparepart, layanan).
 *
 * Dipakai bersama oleh Store dan Update Request agar aturannya tidak
 * menyimpang antar form. Dua hal yang dijaga:
 *
 * 1. Nama hanya boleh huruf, angka, spasi, dan tanda baca wajar. Karakter
 *    seperti `#`, `$`, `%`, `@`, `{`, `}` ditolak karena hampir selalu
 *    berasal dari salah ketik, bukan nama barang yang sah.
 * 2. Perbandingan duplikat mengabaikan kapitalisasi dan spasi berlebih
 *    ("Oli Mesin" = "oli mesin" = "  OLI MESIN ").
 */
class ValidasiNama
{
    /**
     * Pola nama yang diterima.
     *
     * Diizinkan: huruf (termasuk beraksen), angka, spasi, dan tanda baca yang
     * lazim pada nama barang/jasa/orang.
     *
     * Contoh sah:
     *   "Oli Mesin 5W-30", "Filter Udara", "Kaki-kaki",
     *   "Busi Iridium (NGK)", "Body & Cat", "Andi Wijaya, S.T.",
     *   "Ban 185/65 R15", "Minyak Rem DOT 4"
     */
    public const POLA = "/^[\p{L}\p{N}\s.,\-\_\/()&'\"°]+$/u";

    /**
     * Normalisasi untuk perbandingan duplikat: rapikan spasi + huruf kecil.
     */
    public static function normalkan(?string $nama): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $nama)), 'UTF-8');
    }

    /**
     * Apakah nama mengandung karakter yang tidak diizinkan.
     */
    public static function mengandungKarakterTerlarang(?string $nama): bool
    {
        $nama = (string) $nama;

        return $nama !== '' && preg_match(self::POLA, $nama) !== 1;
    }
}
