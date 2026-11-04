<?php

namespace App\Rules;

use App\Models\Mobil;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Plat nomor unik, dengan pesan berbeda untuk plat milik akun sendiri dan
 * plat milik akun pelanggan lain (paling sering salah ketik).
 */
class PlatBelumTerdaftar implements ValidationRule
{
    public function __construct(
        private int $idPelanggan,
        private ?int $kecualiIdMobil = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $mobil = Mobil::where('plat_nomor', $value)
            ->when($this->kecualiIdMobil !== null, fn ($q) => $q->whereKeyNot($this->kecualiIdMobil))
            ->first(['id_mobil', 'id_pelanggan']);

        if ($mobil === null) {
            return;
        }

        $fail($mobil->id_pelanggan === $this->idPelanggan
            ? "Plat {$value} sudah ada di Mobil Saya."
            : "Plat {$value} sudah terdaftar di akun pelanggan lain. Periksa kembali plat nomornya.");
    }
}
