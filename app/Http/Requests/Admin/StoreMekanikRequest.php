<?php

namespace App\Http\Requests\Admin;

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
            'nama' => ['required', 'string', 'min:4', 'max:40'],
            // Spesialis berupa teks bebas: bidang keahlian mekanik tidak
            // terbatas pada daftar tertentu di dokumen konsep.
            'spesialis' => ['required', 'string', 'min:3', 'max:20'],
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
            'spesialis.required' => 'Field spesialis harus diisi!',
            'spesialis.min' => 'Spesialis minimal 3 karakter!',
            'spesialis.max' => 'Spesialis maksimal 20 karakter!',
            'no_hp.required' => 'Field nomor hp mekanik harus diisi!',
            'no_hp.digits_between' => 'Nomor HP harus berupa angka 10–13 digit!',
        ];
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
