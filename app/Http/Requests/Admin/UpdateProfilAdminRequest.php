<?php

namespace App\Http\Requests\Admin;

use App\Rules\MaxPasswordBytes;
use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateProfilAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'regex:'.ValidasiNama::POLA],
            'email' => [
                'required', 'string', 'email', 'max:150',
                Rule::unique('tb_user', 'email')->ignore($this->user()->id_user, 'id_user'),
            ],
            'no_hp' => ['nullable', ValidasiNama::ATURAN_NO_HP],
            'password' => ['nullable', 'string', Password::min(8), new MaxPasswordBytes],
        ];
    }

    /**
     * Spasi dan tanda hubung pada no HP dibuang, jadi "0812 3456 7890"
     * tetap diterima sebagai angka.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->no_hp)) {
            $this->merge(['no_hp' => preg_replace('/[\\s-]+/', '', $this->no_hp)]);
        }
    }
}
