<?php

namespace App\Http\Requests\Admin;

use App\Rules\MaxPasswordBytes;
use App\Support\PasswordVerifier;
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
            'name' => ['required', 'string', 'min:4', 'max:100', 'regex:'.ValidasiNama::POLA],
            'email' => [
                'required', 'string', 'email', 'max:150',
                Rule::unique('tb_user', 'email')->ignore($this->user()->id_user, 'id_user'),
            ],
            'no_hp' => ['nullable', ValidasiNama::ATURAN_NO_HP],
            'password' => ['nullable', 'string', 'confirmed', Password::min(8), new MaxPasswordBytes],
            'current_password' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.confirmed' => 'Ulangi password baru tidak sama.',
            'name.min' => 'Nama minimal :min karakter.',
        ];
    }

    /**
     * Mengganti email atau password wajib membuktikan password saat ini,
     * agar sesi yang tertinggal terbuka tidak bisa dipakai mengambil alih akun.
     * Verifikasi memakai PasswordVerifier karena akun lama bisa ber-hash Argon.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $user = $this->user();
                $gantiPassword = filled($this->input('password'));
                $gantiEmail = $this->input('email') !== $user->email;

                if (! $gantiPassword && ! $gantiEmail) {
                    return;
                }

                $lama = (string) $this->input('current_password');

                if ($lama === '' || ! PasswordVerifier::check($lama, $user->password)) {
                    $validator->errors()->add(
                        'current_password',
                        'Password saat ini salah atau belum diisi. Wajib diisi untuk mengganti email atau password.',
                    );
                }
            },
        ];
    }

    /**
     * Nama/email dirapikan spasi tepinya; spasi & tanda hubung no HP dibuang
     * sehingga "0812 3456 7890" tetap diterima sebagai angka.
     */
    protected function prepareForValidation(): void
    {
        $data = [
            'name' => ValidasiNama::rapikan($this->input('name')),
            'email' => trim((string) $this->input('email')),
        ];

        if (is_string($this->no_hp)) {
            $data['no_hp'] = preg_replace('/[\\s-]+/', '', $this->no_hp);
        }

        $this->merge($data);
    }
}
