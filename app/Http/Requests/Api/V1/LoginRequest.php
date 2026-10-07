<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            // Batas 255 mencegah body raksasa di-hash sebelum kredensial dicek.
            'password' => ['required', 'string', 'max:255'],
        ];
    }
}
