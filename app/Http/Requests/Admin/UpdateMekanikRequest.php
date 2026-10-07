<?php

namespace App\Http\Requests\Admin;

use App\Models\Mekanik;
use App\Support\ValidasiNama;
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
            'nama' => [
                'required', 'string', 'min:4', 'max:40',
                'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u',
                $this->checkValidationName(),
            ],
            'spesialis' => ['required', 'string', 'min:3', 'max:20', 'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u'],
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
            'nama.regex' => 'Nama mekanik harus menggunakan huruf dan tidak boleh memakai simbol seperti #, $, %, @, atau { }.',
            'spesialis.required' => 'Field spesialis harus diisi!',
            'spesialis.min' => 'Spesialis minimal 3 karakter!',
            'spesialis.max' => 'Spesialis maksimal 20 karakter!',
            'spesialis.regex' => 'Spesialis harus menggunakan huruf dan tidak boleh memakai simbol seperti #, $, %, @, atau { }.',
            'no_hp.required' => 'Field nomor hp mekanik harus diisi!',
            'no_hp.digits_between' => 'Nomor HP harus berupa angka 10–13 digit!',
        ];
    }

    /**
     * Tolak nama yang sudah dipakai mekanik LAIN.
     *
     * Perbandingan memakai LOWER() di sisi database agar kapitalisasi tidak
     * berpengaruh. Baris yang sedang diedit dikecualikan, supaya menyimpan
     * tanpa mengubah nama tidak dianggap bentrok dengan dirinya sendiri.
     */
    private function checkValidationName(): callable
    {
        return function (string $atribut, mixed $nilai, callable $gagal) {
            $mekanik = $this->route('mekanik');

            $ada = Mekanik::whereRaw('LOWER(nama) = ?', [ValidasiNama::normalkan($nilai)])
                ->when($mekanik !== null, fn ($q) => $q->where('id_mekanik', '!=', $mekanik->id_mekanik))
                ->exists();

            if ($ada) {
                $gagal('Mekanik dengan nama ini sudah terdaftar. Gunakan nama lain.');
            }
        };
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
