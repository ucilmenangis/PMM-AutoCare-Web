<?php

namespace App\Http\Requests\Admin;

use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CatatPembayaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['catatan' => ValidasiNama::rapikan($this->input('catatan'))]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'id_metode' => [
                'required', 'integer',
                Rule::exists('tb_metode_bayar', 'id_metode')->where('aktif', true),
            ],
            'catatan' => ['nullable', 'string', 'max:255', 'regex:'.ValidasiNama::POLA],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_metode.required' => 'Harap pilih metode pembayaran.',
            'id_metode.exists' => 'Metode pembayaran tidak ditemukan atau sudah tidak aktif.',
            'catatan.max' => 'Catatan maksimal :max karakter.',
            'catatan.regex' => 'Catatan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ];
    }
}
