<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\PlatBelumTerdaftar;
use App\Rules\PlatNomor;
use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMobilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plat_nomor' => [
                'required', 'string', 'max:20', new PlatNomor,
                new PlatBelumTerdaftar($this->user()->pelanggan->id_pelanggan, (int) $this->route('id')),
            ],
            'merk' => ['required', 'string', 'max:50', 'regex:'.ValidasiNama::POLA],
            'tipe' => ['required', 'string', 'max:50', 'regex:'.ValidasiNama::POLA],
            'tahun' => ['required', 'integer', 'digits:4', 'min:1900', 'max:'.(date('Y') + 1)],
        ];
    }

    /**
     * Plat diseragamkan dulu agar format dan cek unik tidak meleset karena
     * beda huruf besar kecil atau spasi.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->plat_nomor)) {
            $this->merge(['plat_nomor' => ValidasiNama::normalkanPlat($this->plat_nomor)]);
        }
    }
}
