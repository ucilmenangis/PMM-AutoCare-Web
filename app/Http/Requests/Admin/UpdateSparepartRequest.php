<?php

namespace App\Http\Requests\Admin;

use App\Models\Sparepart;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSparepartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:100', $this->checkValidationName()],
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
     * Tolak nama yang sudah dipakai sparepart LAIN.
     *
     * Perbandingan memakai LOWER() di sisi database agar kapitalisasi tidak
     * berpengaruh. Baris yang sedang diedit dikecualikan, agar menyimpan
     * tanpa mengubah nama tidak dianggap bentrok dengan dirinya sendiri.
     */
    private function checkValidationName(): callable
    {
        return function (string $atribut, mixed $nilai, callable $gagal) {
            $sparepart = $this->route('sparepart');

            $ada = Sparepart::whereRaw('LOWER(nama) = ?', [Sparepart::normalkanNama($nilai)])
                ->when($sparepart !== null, fn ($q) => $q->where('id_sparepart', '!=', $sparepart->id_sparepart))
                ->exists();

            if ($ada) {
                $gagal('Sparepart dengan nama ini sudah terdaftar. Gunakan nama lain.');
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
