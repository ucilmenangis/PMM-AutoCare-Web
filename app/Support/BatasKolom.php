<?php

namespace App\Support;

/**
 * Batas nilai kolom numerik; angka ini harus selaras dengan tipe kolom migrasi agar
 * nilai di luar jangkauan ditolak sebagai pesan validasi, bukan SQLSTATE[22003].
 */
class BatasKolom
{
    /** `decimal(12,2)`, maksimum 10 digit di depan koma. */
    public const UANG_MAKS = 9999999999.99;

    /** `int unsigned` */
    public const INT_MAKS = 4294967295;

    /** `smallint unsigned` */
    public const SMALLINT_MAKS = 65535;
}
