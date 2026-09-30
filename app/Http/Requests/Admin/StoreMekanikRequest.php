<?php

namespace App\Http\Requests\Admin;

use App\Models\Mekanik;
use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;

class StoreMekanikRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Nama hanya huruf/angka/tanda baca wajar — `#`, `$`, `%`, `@`
            // ditolak karena hampir selalu salah ketik.
            'nama' => [
                'required', 'string', 'min:4', 'max:40',
                'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u',
                $this->checkValidationName(),
            ],
            // Spesialis berupa teks bebas: bidang keahlian mekanik tidak
            // terbatas pada daftar tertentu di dokumen konsep.
            'spesialis' => ['required', 'string', 'min:3', 'max:20', 'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u'],
            // `digits_between` sudah menyiratkan "hanya angka", sehingga tidak
            // perlu regex terpisah.
            'no_hp' => ['required', 'digits_between:10,13'],
        ];
    }

    /**
     * Pesan berbahasa Indonesia untuk SETIAP aturan yang bisa dilanggar.
     *
     * Menutup hanya `.required` membuat pelanggaran lain (mis. terlalu pendek)
     * jatuh ke pesan bawaan Laravel berbahasa Inggris.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Field nama harus diisi!',
            'nama.min' => 'Nama mekanik minimal 4 karakter!',
            'nama.max' => 'Nama mekanik maksimal 40 karakter!',
            'nama.regex' => 'Nama mekanik harus mengandung huruf dan tidak boleh memakai simbol seperti #, $, %, @, atau { }.',
            'spesialis.required' => 'Field spesialis harus diisi!',
            'spesialis.min' => 'Spesialis minimal 3 karakter!',
            'spesialis.max' => 'Spesialis maksimal 20 karakter!',
            'spesialis.regex' => 'Spesialis harus mengandung huruf dan tidak boleh memakai simbol seperti #, $, %, @, atau { }.',
            'no_hp.required' => 'Field nomor hp mekanik harus diisi!',
            'no_hp.digits_between' => 'Nomor HP harus berupa angka 10–13 digit!',
        ];
    }

    /**
     * Tolak nama yang sudah dipakai mekanik lain.
     *
     * Perbandingan memakai LOWER() di sisi database supaya kapitalisasi tidak
     * berpengaruh ("Andi Wijaya" = "ANDI WIJAYA"), dan hanya mempertimbangkan
     * mekanik yang masih aktif — nama bekas mekanik yang sudah dihapus
     * (soft delete) boleh dipakai ulang.
     */
    private function checkValidationName(): callable
    {
        return function (string $atribut, mixed $nilai, callable $gagal) {
            $ada = Mekanik::whereRaw('LOWER(nama) = ?', [ValidasiNama::normalkan($nilai)])->exists();

            if ($ada) {
                $gagal('Mekanik dengan nama ini sudah terdaftar. Gunakan nama lain atau edit data yang sudah ada.');
            }
        };
    }

    protected function prepareForValidation(): void
    {
        // Rapikan spasi berlebih tanpa memaksa kapitalisasi tertentu,
        // agar admin tetap bebas menuliskan nama bidang keahlian.
        $this->merge([
            'nama' => is_string($this->nama) ? trim($this->nama) : $this->nama,
            'spesialis' => is_string($this->spesialis) ? trim($this->spesialis) : $this->spesialis,
        ]);
    }
}
