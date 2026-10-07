<?php

namespace App\Http\Requests\Admin;

use App\Models\Sparepart;
use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;

class StoreSparepartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => [
                'required', 'string', 'min:3', 'max:100',
                'regex:'.ValidasiNama::POLA,
                $this->checkValidationName(),
            ],
            // Satuan berupa teks bebas (liter, pcs, set, unit, ...) dengan
            // saran dari nilai yang sudah pernah dipakai.
            'satuan' => ['required', 'string', 'max:20', 'regex:'.ValidasiNama::POLA],
            // Batas atas WAJIB ada: kolomnya decimal(12,2), sehingga nilai
            // lebih besar memicu SQLSTATE[22003] dan admin hanya melihat
            // "Gagal Menyimpan" tanpa penjelasan.
            'harga' => ['required', 'numeric', 'min:'.Sparepart::HARGA_MIN, 'max:'.Sparepart::HARGA_MAKS],
            'stok' => ['required', 'integer', 'min:0', 'max:'.Sparepart::STOK_MAKS],
            'stok_minimal' => ['required', 'integer', 'min:0', 'max:'.Sparepart::STOK_MAKS],
        ];
    }

    public function messages(): array
    {
        return [
            'nama.required' => 'Nama sparepart wajib diisi.',
            'nama.min' => 'Nama sparepart minimal 3 karakter.',
            'nama.max' => 'Nama sparepart maksimal 100 karakter.',
            'nama.regex' => 'Nama sparepart tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
            'satuan.required' => 'Satuan wajib diisi.',
            'satuan.regex' => 'Satuan tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
            'harga.required' => 'Harga wajib diisi.',
            'harga.numeric' => 'Harga harus berupa angka.',
            'harga.min' => 'Harga sparepart harus lebih dari Rp0.',
            'harga.max' => 'Harga maksimal Rp :max.',
            'stok.required' => 'Stok wajib diisi.',
            'stok.integer' => 'Stok harus berupa angka bulat.',
            'stok.min' => 'Stok tidak boleh negatif.',
            'stok.max' => 'Stok maksimal :max.',
            'stok_minimal.required' => 'Stok minimal wajib diisi.',
            'stok_minimal.integer' => 'Stok minimal harus berupa angka bulat.',
            'stok_minimal.min' => 'Stok minimal tidak boleh negatif.',
            'stok_minimal.max' => 'Stok minimal maksimal :max.',
        ];
    }

    /**
     * Tolak nama yang sudah dipakai sparepart lain.
     *
     * Perbandingan memakai LOWER() di sisi database supaya kapitalisasi tidak
     * berpengaruh ("Oli Mesin" = "oli mesin").
     */
    private function checkValidationName(): callable
    {
        return function (string $atribut, mixed $nilai, callable $gagal) {
            $ada = Sparepart::whereRaw('LOWER(nama) = ?', [ValidasiNama::normalkan($nilai)])->exists();

            if ($ada) {
                $gagal('Sparepart dengan nama ini sudah terdaftar. Gunakan nama lain atau edit data yang sudah ada.');
            }
        };
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nama' => is_string($this->nama) ? trim($this->nama) : $this->nama,
            'satuan' => is_string($this->satuan) ? trim($this->satuan) : $this->satuan,
        ]);
    }
}
