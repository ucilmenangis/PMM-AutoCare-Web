<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\MaxPasswordBytes;
use App\Support\ValidasiNama;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateProfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $idUser = $this->user()->id_user;

        $aturan = [
            'nama' => ['required', 'string', 'max:100', 'regex:'.ValidasiNama::POLA],
            'email' => [
                'required', 'string', 'email', 'max:150',
                // Saat OTP aktif, bentrok dicek di controller terhadap tb_user.email
                // DAN tb_user.email_baru, supaya kodenya tunggal: EMAIL_SUDAH_DIPAKAI.
                ...(config('app.otp_aktif') ? [] : [Rule::unique('tb_user', 'email')->ignore($idUser, 'id_user')]),
            ],
            'no_hp' => ['required', ValidasiNama::ATURAN_NO_HP],
            'alamat' => [
                'nullable', 'string', 'max:500',
                'regex:'.ValidasiNama::POLA,
            ],
            'password' => ['nullable', 'string', Password::min(8), new MaxPasswordBytes],
        ];

        if (config('app.otp_aktif')) {
            // Konfirmasi password saat ini untuk mengubah email; kewajibannya
            // bergantung pada apakah email benar-benar berubah (dicek controller).
            $aturan['password_saat_ini'] = ['nullable', 'string'];
        }

        return $aturan;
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

        // Email selalu dibandingkan dalam huruf kecil saat OTP aktif.
        if (config('app.otp_aktif') && is_string($this->email)) {
            $data['email'] = mb_strtolower(trim($this->email));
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
