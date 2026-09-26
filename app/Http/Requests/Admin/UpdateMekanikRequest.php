<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMekanikRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'min:4', 'max:40'],
            'spesialis' => ['required', 'string', 'min:3', 'max:20'],
            // `digits_between` sudah menyiratkan "hanya angka".
            'no_hp' => ['required', 'digits_between:10,13'],
            'aktif' => ['required', 'boolean'],
        ];
    }

    /**
     * Pesan berbahasa Indonesia untuk SETIAP aturan yang bisa dilanggar,
     * agar tidak ada pelanggaran yang jatuh ke pesan bawaan berbahasa Inggris.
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
        $this->merge([
            'nama' => is_string($this->nama) ? trim($this->nama) : $this->nama,
            'spesialis' => is_string($this->spesialis) ? trim($this->spesialis) : $this->spesialis,
            // Checkbox tidak terkirim saat tidak dicentang, jadi default-kan 0.
            'aktif' => $this->boolean('aktif'),
        ]);
    }
}
