<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;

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

    /** Plat nomor Indonesia setelah dinormalkan, contoh: N 1234 AB, B 12 C. */
    public const POLA_PLAT = '/^[A-Z]{1,2} [0-9]{1,4}( [A-Z]{1,3})?$/';

    /** No HP: hanya angka, sama dengan aturan no HP mekanik. */
    public const ATURAN_NO_HP = 'digits_between:10,13';

    /**
     * Seragamkan plat ke huruf besar dengan satu spasi antar bagian, sehingga
     * "n1234ab" dan "N  1234 AB" tersimpan sama: "N 1234 AB".
     */
    public static function normalkanPlat(?string $plat): string
    {
        $plat = strtoupper(preg_replace('/\s+/', '', (string) $plat));

        return trim((string) preg_replace('/^([A-Z]{1,2})([0-9]{1,4})([A-Z]{0,3})$/', '$1 $2 $3', $plat));
    }

    public static function normalkan(?string $nama): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $nama)), 'UTF-8');
    }

    /**
     * Rapikan teks bebas sebelum divalidasi: buang spasi tepi dan spasi ganda.
     *
     * Dipakai `prepareForValidation()` agar " minta   ganti oli " tersimpan
     * sebagai "minta ganti oli" dan cek panjang tidak dihitung dari spasi.
     */
    public static function rapikan(?string $teks): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $teks));
    }

    /**
     * Aturan "nama belum dipakai" untuk data master (mekanik, sparepart).
     *
     * `$kecualiId` diisi saat mengubah data agar baris itu tidak bentrok
     * dengan namanya sendiri. Soft delete tetap dihormati model.
     *
     * @param  class-string<Model>  $model
     */
    public static function aturanUnik(string $model, string $kolom = 'nama', ?int $kecualiId = null): Closure
    {
        return function (string $atribut, mixed $nilai, Closure $gagal) use ($model, $kolom, $kecualiId): void {
            $query = $model::query()->whereRaw("LOWER({$kolom}) = ?", [self::normalkan($nilai)]);

            if ($kecualiId !== null) {
                $query->whereKeyNot($kecualiId);
            }

            if ($query->exists()) {
                $gagal('Nama ini sudah terdaftar. Gunakan nama lain atau edit data yang sudah ada.');
            }
        };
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
