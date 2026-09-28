<?php

namespace App\Http\Requests\Admin;

use App\Models\Sparepart;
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
            'nama' => ['required', 'string', 'max:100', $this->checkValidationName()],
            // Satuan berupa teks bebas (liter, pcs, set, unit, ...) dengan
            // saran dari nilai yang sudah pernah dipakai.
            'satuan' => ['required', 'string', 'max:20'],
            'harga' => ['required', 'numeric', 'min:0'],
            'stok' => ['required', 'integer', 'min:0'],
            'stok_minimal' => ['required', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama.required' => 'Nama sparepart wajib diisi.',
            'nama.max' => 'Nama sparepart maksimal 100 karakter.',
            'satuan.required' => 'Satuan wajib diisi.',
            'harga.required' => 'Harga wajib diisi.',
            'harga.min' => 'Harga tidak boleh negatif.',
            'stok.required' => 'Stok wajib diisi.',
            'stok.min' => 'Stok tidak boleh negatif.',
            'stok_minimal.required' => 'Stok minimal wajib diisi.',
            'stok_minimal.min' => 'Stok minimal tidak boleh negatif.',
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
            $ada = Sparepart::whereRaw('LOWER(nama) = ?', [Sparepart::normalkanNama($nilai)])->exists();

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
