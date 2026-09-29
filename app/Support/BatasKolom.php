<?php

namespace App\Support;

/**
 * Batas nilai kolom numerik di database.
 *
 * Angka-angka ini HARUS selaras dengan tipe kolom pada migrasi. Tanpa validasi
 * yang cocok, nilai di luar jangkauan baru ketahuan saat query dijalankan, dan
 * admin hanya melihat "Gagal Menyimpan" disertai SQLSTATE[22003] — bukan pesan
 * yang bisa ditindaklanjuti.
 *
 *   decimal(12,2)     -> maksimal 9.999.999.999,99  (10 digit bulat)
 *   int unsigned      -> maksimal 4.294.967.295
 *   smallint unsigned -> maksimal 65.535
 */
class BatasKolom
{
    /** `decimal(12,2)` — maksimum 10 digit di depan koma. */
    public const UANG_MAKS = 9999999999.99;

    /** `int unsigned` */
    public const INT_MAKS = 4294967295;

    /** `smallint unsigned` */
    public const SMALLINT_MAKS = 65535;
}
