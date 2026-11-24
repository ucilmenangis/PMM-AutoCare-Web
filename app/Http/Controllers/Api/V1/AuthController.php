<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\KirimUlangOtpRequest;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\LupaPasswordRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Requests\Api\V1\ResetPasswordRequest;
use App\Http\Requests\Api\V1\VerifikasiOtpRequest;
use App\Http\Resources\Api\V1\PelangganResource;
use App\Http\Responses\ApiResponse;
use App\Models\OtpEmail;
use App\Models\User;
use App\Services\KodeVerifikasiService;
use App\Support\PasswordVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Autentikasi API untuk aplikasi mobile, yang hanya dipakai pelanggan.
 * Admin dan pemilik bekerja lewat panel web.
 *
 * Alur verifikasi email dibalik flag `app.otp_aktif`, supaya aplikasi versi
 * lama tetap jalan sampai versi baru siap (PRD_VERIFIKASI_OTP_EMAIL.md).
 */
class AuthController extends Controller
{
    /**
     * POST /api/v1/auth/register: buat akun + profil pelanggan sekaligus.
     */
    public function register(RegisterRequest $request, KodeVerifikasiService $kodeVerifikasi): JsonResponse
    {
        $data = $request->validated();

        if (! config('app.otp_aktif')) {
            $user = DB::transaction(function () use ($data) {
                $user = User::create([
                    'name' => $data['nama'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'role' => User::ROLE_PELANGGAN,
                    'no_hp' => $data['no_hp'],
                ]);

                $user->pelanggan()->create([
                    'nama' => $data['nama'],
                    'no_hp' => $data['no_hp'],
                    'alamat' => $data['alamat'] ?? null,
                ]);

                return $user;
            });

            return ApiResponse::success([
                'token' => $user->createToken('mobile')->plainTextToken,
                'pelanggan' => new PelangganResource($user->pelanggan()->with('user')->firstOrFail()),
            ], 'Registrasi berhasil', 201);
        }

        $email = $kodeVerifikasi->normalkanEmail($data['email']);

        // Batas kirim dicek sebelum akun dibuat: register yang ditolak tidak
        // meninggalkan akun sampah dan tidak mengirim email.
        $kodeVerifikasi->pastikanBolehKirim($email, OtpEmail::KEPERLUAN_DAFTAR, null, $request->ip(), cekJedaDaftarIp: true);

        $user = DB::transaction(function () use ($data, $email) {
            $user = User::create([
                'name' => $data['nama'],
                'email' => $email,
                'email_verified_at' => null,
                'password' => $data['password'],
                'role' => User::ROLE_PELANGGAN,
                'no_hp' => $data['no_hp'],
            ]);

            $user->pelanggan()->create([
                'nama' => $data['nama'],
                'no_hp' => $data['no_hp'],
                'alamat' => $data['alamat'] ?? null,
            ]);

            return $user;
        });

        $otp = $kodeVerifikasi->kirim($email, OtpEmail::KEPERLUAN_DAFTAR, $user, $request->ip(), cekJedaDaftarIp: true);
        $kodeVerifikasi->catatDaftarSukses((string) $request->ip());

        return ApiResponse::success([
            'status' => 'menunggu_verifikasi',
            'email' => $email,
            'kedaluwarsa_at' => $otp->kedaluwarsa_at->toIso8601ZuluString(),
        ], 'Registrasi berhasil. Masukkan kode yang dikirim ke email Anda.', 201);
    }

    /**
     * POST /api/v1/auth/login
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = config('app.otp_aktif')
            ? User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($data['email']))])->first()
            : User::where('email', $data['email'])->first();

        if ($user === null || ! PasswordVerifier::check($data['password'], $user->password)) {
            // Pesan sengaja tidak membedakan email salah vs password salah.
            return ApiResponse::error('Email atau password salah', 401, ['kode' => 'UNAUTHENTICATED']);
        }

        if (! $user->isPelanggan()) {
            return ApiResponse::error(
                'Akun ini hanya untuk panel web.',
                403,
                ['kode' => 'FORBIDDEN'],
            );
        }

        if (config('app.otp_aktif') && ! $user->emailTerverifikasi()) {
            return ApiResponse::error(
                'Verifikasi email dulu. Kode sudah dikirim ke email Anda.',
                403,
                ['kode' => 'EMAIL_BELUM_VERIFIKASI', 'email' => $user->email],
            );
        }

        return $this->terbitkanToken($user, 'Login berhasil');
    }

    /**
     * POST /api/v1/auth/verifikasi-otp: kode daftar yang benar menghasilkan token.
     */
    public function verifikasiOtp(VerifikasiOtpRequest $request, KodeVerifikasiService $kodeVerifikasi): JsonResponse
    {
        if (! config('app.otp_aktif')) {
            return $this->fiturNonaktif();
        }

        $data = $request->validated();
        $user = User::whereRaw('LOWER(email) = ?', [$data['email']])->first();

        if ($user === null) {
            throw $this->kodeTidakDitemukan();
        }

        $kodeVerifikasi->periksa($data['email'], OtpEmail::KEPERLUAN_DAFTAR, $data['kode']);

        if (! $user->emailTerverifikasi()) {
            $user->email_verified_at = now();
            $user->save();
        }

        return $this->terbitkanToken($user, 'Email berhasil diverifikasi');
    }

    /**
     * POST /api/v1/auth/kirim-ulang-otp
     */
    public function kirimUlangOtp(KirimUlangOtpRequest $request, KodeVerifikasiService $kodeVerifikasi): JsonResponse
    {
        if (! config('app.otp_aktif')) {
            return $this->fiturNonaktif();
        }

        $data = $request->validated();
        $email = $data['email'];
        $keperluan = $data['keperluan'];
        $netral = ApiResponse::success(
            ['email' => $email],
            'Kode dikirim bila permintaan masih berlaku.',
        );

        $user = User::whereRaw('LOWER(email) = ?', [$email])
            ->where('role', User::ROLE_PELANGGAN)
            ->first();

        // Tidak ada akun / permintaan tidak relevan: jangan kirim email acak.
        if ($user === null) {
            return $netral;
        }

        if ($keperluan === OtpEmail::KEPERLUAN_DAFTAR && $user->emailTerverifikasi()) {
            return $netral;
        }

        if ($keperluan === OtpEmail::KEPERLUAN_GANTI_EMAIL && $user->email_baru !== $email) {
            return $netral;
        }

        $otp = $kodeVerifikasi->kirim($email, $keperluan, $user, $request->ip());

        return ApiResponse::success([
            'email' => $email,
            'keperluan' => $keperluan,
            'kedaluwarsa_at' => $otp->kedaluwarsa_at->toIso8601ZuluString(),
        ], 'Kode baru sudah dikirim.');
    }

    /**
     * POST /api/v1/auth/lupa-password: respons selalu sama, email hanya dikirim
     * bila alamat itu benar-benar terdaftar.
     */
    public function lupaPassword(LupaPasswordRequest $request, KodeVerifikasiService $kodeVerifikasi): JsonResponse
    {
        if (! config('app.otp_aktif')) {
            return $this->fiturNonaktif();
        }

        $data = $request->validated();
        $pesan = 'Kode dikirim bila email terdaftar. Periksa kotak masuk Anda.';

        $user = User::whereRaw('LOWER(email) = ?', [$data['email']])
            ->where('role', User::ROLE_PELANGGAN)
            ->first();

        if ($user !== null) {
            try {
                $kodeVerifikasi->kirim($data['email'], OtpEmail::KEPERLUAN_RESET, $user, $request->ip());
            } catch (ApiException $e) {
                // Batas kirim tidak boleh membocorkan email mana yang terdaftar.
                if ($e->getStatus() !== 429) {
                    throw $e;
                }

                Log::info('Permintaan lupa password dibatasi', [
                    'email' => $data['email'],
                    'kode' => $e->getErrorCode(),
                ]);
            }
        }

        return ApiResponse::success(['email' => $data['email']], $pesan);
    }

    /**
     * POST /api/v1/auth/reset-password: kode reset yang benar mengganti password
     * dan mencabut semua token pelanggan.
     */
    public function resetPassword(ResetPasswordRequest $request, KodeVerifikasiService $kodeVerifikasi): JsonResponse
    {
        if (! config('app.otp_aktif')) {
            return $this->fiturNonaktif();
        }

        $data = $request->validated();

        $user = User::whereRaw('LOWER(email) = ?', [$data['email']])
            ->where('role', User::ROLE_PELANGGAN)
            ->first();

        if ($user === null) {
            throw $this->kodeTidakDitemukan();
        }

        $kodeVerifikasi->periksa($data['email'], OtpEmail::KEPERLUAN_RESET, $data['kode']);

        DB::transaction(function () use ($user, $data) {
            $user->password = $data['password'];
            $user->save();

            // Semua perangkat harus masuk ulang dengan password baru.
            $user->tokens()->delete();
        });

        return ApiResponse::success(null, 'Password berhasil diubah. Silakan masuk kembali.');
    }

    /**
     * POST /api/v1/auth/logout: cabut token yang sedang dipakai.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(null, 'Logout berhasil');
    }

    /**
     * Bentuk respons token yang sama untuk login dan verifikasi OTP.
     */
    private function terbitkanToken(User $user, string $pesan): JsonResponse
    {
        $pelanggan = $user->pelanggan()->with('user')->first();

        if ($pelanggan === null) {
            return ApiResponse::error(
                'Profil pelanggan tidak ditemukan. Hubungi bengkel.',
                403,
                ['kode' => 'FORBIDDEN'],
            );
        }

        return ApiResponse::success([
            'token' => $user->createToken('mobile')->plainTextToken,
            'role' => $user->role,
            'user' => [
                'id' => $user->id_user,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'no_hp' => $user->no_hp,
            ],
            'pelanggan' => new PelangganResource($pelanggan),
        ], $pesan);
    }

    private function kodeTidakDitemukan(): ApiException
    {
        return new ApiException(
            'Kode tidak ditemukan atau sudah kedaluwarsa. Minta kirim ulang.',
            'OTP_KEDALUWARSA',
            422,
            ['kode' => 'OTP_KEDALUWARSA'],
        );
    }

    private function fiturNonaktif(): JsonResponse
    {
        return ApiResponse::error(
            'Fitur verifikasi email belum aktif.',
            404,
            ['kode' => 'FITUR_NONAKTIF'],
        );
    }
}
