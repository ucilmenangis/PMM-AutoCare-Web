<?php

namespace App\Http\Requests\Admin;

use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;

class TolakPesananRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Spasi tepi dibuang dulu agar "     " tidak lolos cek minimal. */
    protected function prepareForValidation(): void
    {
        $this->merge(['keterangan' => ValidasiNama::rapikan($this->input('keterangan'))]);
    }

    public function rules(): array
    {
        return [
            'keterangan' => [
                'required', 'string', 'min:5', 'max:1000',
                'regex:'.ValidasiNama::POLA,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'keterangan.required' => 'Harap isi alasan penolakan pesanan.',
            'keterangan.min' => 'Alasan penolakan minimal :min karakter agar jelas bagi pelanggan.',
            'keterangan.max' => 'Alasan penolakan maksimal :max karakter.',
            'keterangan.regex' => 'Alasan penolakan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ];
    }
}
