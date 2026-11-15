<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Plat nomor setelah dinormalkan: hanya huruf, angka, dan spasi, serta wajib
 * mengandung huruf dan angka. Pengecekan dipisah agar pesannya tepat.
 */
class PlatNomor implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $plat = (string) $value;

        // Kosong sudah ditangani aturan required.
        if ($plat === '') {
            return;
        }

        if (preg_match('/^[A-Z0-9 ]+$/', $plat) !== 1) {
            $fail('Plat nomor hanya boleh berisi huruf, angka, dan spasi.');

            return;
        }

        if (preg_match('/[A-Z]/', $plat) !== 1 || preg_match('/[0-9]/', $plat) !== 1) {
            $fail('Plat nomor harus berisi huruf dan angka.');
        }
    }
}
