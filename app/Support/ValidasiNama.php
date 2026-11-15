<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Aturan validasi nama data master (mekanik, sparepart, layanan), dipakai bersama
 * Store & Update Request: hanya karakter wajar, dan duplikat mengabaikan kapitalisasi/spasi.
 */
class ValidasiNama
{
    /**
     * Pola nama yang diterima: huruf (termasuk beraksen), angka, spasi, dan tanda baca lazim,
     * contoh "Oli Mesin 5W-30", "Busi Iridium (NGK)", "Ban 185/65 R15".
     */
    public const POLA = "/^[\p{L}\p{N}\s.,\-\_\/()&'\"°]+$/u";

    /** No HP: hanya angka, sama dengan aturan no HP mekanik. */
    public const ATURAN_NO_HP = 'digits_between:10,13';

    /**
     * Rapikan plat: huruf besar dan spasi rapat; bentuk resmi diberi spasi,
     * sedangkan plat custom seperti "B 1 L1S4" tetap apa adanya.
     */
    public static function normalkanPlat(?string $plat): string
    {
        $rapi = trim((string) preg_replace('/\s+/', ' ', strtoupper((string) $plat)));
        $rapat = str_replace(' ', '', $rapi);

        if (preg_match('/^([A-Z]{1,2})([0-9]{1,4})([A-Z]{0,3})$/', $rapat, $bagian) === 1) {
            return trim("{$bagian[1]} {$bagian[2]} {$bagian[3]}");
        }

        return $rapi;
    }

    /** Kunci plat untuk cek duplikat: huruf besar tanpa spasi. */
    public static function kunciPlat(?string $plat): string
    {
        return str_replace(' ', '', strtoupper((string) $plat));
    }

    public static function normalkan(?string $nama): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $nama)), 'UTF-8');
    }

    /**
     * Rapikan teks bebas: buang spasi tepi dan spasi ganda, dipakai `prepareForValidation()`
     * agar " minta   ganti oli " tersimpan "minta ganti oli" dan panjang tidak dihitung dari spasi.
     */
    public static function rapikan(?string $teks): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $teks));
    }

    /**
     * Aturan "nama belum dipakai" untuk data master; `$kecualiId` diisi saat mengubah
     * agar baris itu tidak bentrok dengan namanya sendiri.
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
