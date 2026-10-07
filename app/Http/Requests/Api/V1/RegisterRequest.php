<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\MaxPasswordBytes;
use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:100', 'regex:'.ValidasiNama::POLA],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:tb_user,email'],
            'password' => ['required', 'string', Password::min(8), new MaxPasswordBytes],
            'no_hp' => ['required', ValidasiNama::ATURAN_NO_HP],
            'alamat' => [
                'nullable', 'string', 'max:500',
                'regex:'.ValidasiNama::POLA,
            ],
        ];
    }

    /**
     * Spasi dan tanda hubung pada no HP dibuang, jadi "0812 3456 7890"
     * tetap diterima sebagai angka. Alamat dirapikan spasi berlebihnya.
     */
    protected function prepareForValidation(): void
    {
        $data = [];

        if (is_string($this->no_hp)) {
            $data['no_hp'] = preg_replace('/[\\s-]+/', '', $this->no_hp);
        }

        if ($this->has('alamat')) {
            $data['alamat'] = ValidasiNama::rapikan($this->input('alamat'));
        }

        $this->merge($data);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'alamat.regex' => 'Alamat hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ];
    }
}
