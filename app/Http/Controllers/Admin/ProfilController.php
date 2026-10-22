<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\MaxPasswordBytes;
use App\Support\PasswordVerifier;
use App\Support\ValidasiNama;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/** Profil admin/pemilik yang sedang login. */
class ProfilController extends Controller
{
    public function show(Request $request): View
    {
        return view('profil.index', [
            'user' => $request->user(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->merge($this->rapikanInput($request));

        $validator = ValidatorFacade::make($request->all(), [
            'name' => ['required', 'string', 'min:4', 'max:100', 'regex:'.ValidasiNama::POLA],
            'email' => [
                'required', 'string', 'email', 'max:150',
                Rule::unique('tb_user', 'email')->ignore($user->id_user, 'id_user'),
            ],
            'no_hp' => ['nullable', ValidasiNama::ATURAN_NO_HP],
            'password' => ['nullable', 'string', 'confirmed', Password::min(8), new MaxPasswordBytes],
            'current_password' => ['nullable', 'string', 'max:255'],
        ], [
            'password.confirmed' => 'Ulangi password baru tidak sama.',
            'name.min' => 'Nama minimal :min karakter.',
        ]);

        $validator->after(function ($validator) use ($request, $user): void {
            $this->periksaPasswordSaatIni($validator, $request, $user);
        });

        $data = $validator->validate();

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'no_hp' => $data['no_hp'] ?? null,
        ]);

        // Password hanya diubah bila diisi (opsional).
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        return redirect()
            ->route('admin.profil.show')
            ->with('sukses', 'Profil berhasil diperbarui.');
    }

    /**
     * Ganti email atau password wajib membuktikan password saat ini.
     * Verifikasi lewat PasswordVerifier karena akun lama bisa ber-hash Argon.
     */
    private function periksaPasswordSaatIni(Validator $validator, Request $request, User $user): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $gantiPassword = filled($request->input('password'));
        $gantiEmail = $request->input('email') !== $user->email;

        if (! $gantiPassword && ! $gantiEmail) {
            return;
        }

        $lama = (string) $request->input('current_password');

        if ($lama === '' || ! PasswordVerifier::check($lama, $user->password)) {
            $validator->errors()->add(
                'current_password',
                'Password saat ini salah atau belum diisi. Wajib diisi untuk mengganti email atau password.',
            );
        }
    }

    /** Nama/email dirapikan; spasi & tanda hubung no HP dibuang. */
    private function rapikanInput(Request $request): array
    {
        $data = [
            'name' => ValidasiNama::rapikan($request->input('name')),
            'email' => trim((string) $request->input('email')),
        ];

        if (is_string($request->no_hp)) {
            $data['no_hp'] = preg_replace('/[\s-]+/', '', $request->no_hp);
        }

        return $data;
    }
}
