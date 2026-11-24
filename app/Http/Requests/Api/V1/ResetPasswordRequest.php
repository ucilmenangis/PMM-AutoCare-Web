<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\MaxPasswordBytes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:150'],
            'kode' => ['required', 'string', 'digits:'.config('app.otp_panjang')],
            'password' => ['required', 'string', 'confirmed', Password::min(8), new MaxPasswordBytes],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => mb_strtolower(trim($this->email))]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kode.digits' => 'Kode harus :digits angka.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];
    }
}
