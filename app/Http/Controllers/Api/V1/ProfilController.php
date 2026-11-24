<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfilRequest;
use App\Http\Requests\Api\V1\VerifikasiEmailRequest;
use App\Http\Resources\Api\V1\PelangganResource;
use App\Http\Responses\ApiResponse;
use App\Mail\EmailBergantiMail;
use App\Models\OtpEmail;
use App\Models\User;
use App\Services\KodeVerifikasiService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Profil pelanggan: email dari tb_user, data lain dari tb_pelanggan,
 * digabung oleh PelangganResource.
 *
 * Saat `app.otp_aktif`, email baru tidak langsung disimpan ke tb_user.email;
 * alamatnya ditahan di tb_user.email_baru sampai kode di alamat itu benar
 * (PRD_VERIFIKASI_OTP_EMAIL.md § 3.4).
 */
class ProfilController extends Controller
{
    /**
     * GET /api/v1/profil
     */
    public function show(Request $request): JsonResponse
    {
        $pelanggan = $request->user()->pelanggan()->with('user')->firstOrFail();

        $data = (new PelangganResource($pelanggan))->toArray($request);
        $data['jumlah_mobil'] = $pelanggan->mobil()->count();
        $data['jumlah_pesanan'] = $pelanggan->pesanan()->count();
        $data['jumlah_selesai'] = $pelanggan->pesanan()->where('status', 'selesai')->count();

        if (config('app.otp_aktif')) {
            $data['email_baru'] = $request->user()->email_baru;
        }

        return ApiResponse::success($data, 'Profil berhasil dimuat');
    }

    /**
     * PUT /api/v1/profil
     */
    public function update(UpdateProfilRequest $request, KodeVerifikasiService $kodeVerifikasi): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $pelanggan = $user->pelanggan()->firstOrFail();

        $otpAktif = (bool) config('app.otp_aktif');
        $emailMasuk = $data['email'];
        $emailBerubah = $otpAktif && mb_strtolower(trim($emailMasuk)) !== mb_strtolower((string) $user->email);

        if ($emailBerubah) {
            $this->pastikanBolehGantiEmail($request, $user);

            // Batas kirim dicek sebelum data diubah: request yang ditolak tidak
            // boleh menyisakan email_baru atau perubahan profil setengah jalan.
            $kodeVerifikasi->pastikanBolehKirim(
                mb_strtolower(trim($emailMasuk)),
                OtpEmail::KEPERLUAN_GANTI_EMAIL,
                $user,
                $request->ip(),
            );
        }

        $emailBaru = $emailBerubah ? mb_strtolower(trim($emailMasuk)) : null;
        $sudahMenunggu = $emailBerubah && $user->email_baru === $emailBaru;

        DB::transaction(function () use ($user, $pelanggan, $data, $emailBerubah, $emailMasuk, $emailBaru): void {
            $user->fill([
                'name' => $data['nama'],
                'no_hp' => $data['no_hp'],
            ]);

            if (! $emailBerubah) {
                // Tanpa OTP (flag mati atau alamat sama): perilaku lama, email langsung disimpan.
                $user->email = $emailMasuk;
            }

            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }

            if ($emailBerubah) {
                $user->email_baru = $emailBaru;
            }

            $user->save();

            $pelanggan->update([
                'nama' => $data['nama'],
                'no_hp' => $data['no_hp'],
                'alamat' => $data['alamat'] ?? null,
            ]);
        });

        if (! $emailBerubah) {
            return ApiResponse::success(
                new PelangganResource($pelanggan->fresh('user')),
                'Profil diperbarui',
            );
        }

        // Alamat yang sama dengan yang sedang menunggu tidak dikirimi kode baru.
        if (! $sudahMenunggu) {
            $kodeVerifikasi->kirim($emailBaru, OtpEmail::KEPERLUAN_GANTI_EMAIL, $user, $request->ip());
        }

        $hasil = (new PelangganResource($pelanggan->fresh('user')))->toArray($request);
        $hasil['email_baru'] = $emailBaru;
        $hasil['menunggu_verifikasi'] = true;

        return ApiResponse::success(
            $hasil,
            $sudahMenunggu
                ? 'Email baru masih menunggu verifikasi.'
                : 'Email baru menunggu verifikasi. Kode dikirim ke alamat baru.',
        );
    }

    /**
     * POST /api/v1/profil/verifikasi-email: alamat baru aktif setelah kode benar.
     * Token yang sedang dipakai tidak dicabut; alamat lama hanya menerima
     * pemberitahuan keamanan.
     */
    public function verifikasiEmail(VerifikasiEmailRequest $request, KodeVerifikasiService $kodeVerifikasi): JsonResponse
    {
        if (! config('app.otp_aktif')) {
            return $this->fiturNonaktif();
        }

        $user = $request->user();
        $emailBaru = $user->email_baru;

        if ($emailBaru === null) {
            throw new ApiException(
                'Tidak ada email baru yang menunggu verifikasi.',
                'EMAIL_BARU_TIDAK_ADA',
                422,
                [
                    'kode' => 'EMAIL_BARU_TIDAK_ADA',
                    'errors' => ['kode' => ['Tidak ada email baru yang menunggu verifikasi.']],
                ],
            );
        }

        $kodeVerifikasi->periksa($emailBaru, OtpEmail::KEPERLUAN_GANTI_EMAIL, $request->validated()['kode']);

        $emailLama = $user->email;

        DB::transaction(function () use ($user, $emailBaru): void {
            $segar = User::whereKey($user->id_user)->lockForUpdate()->firstOrFail();
            $segar->email = $emailBaru;
            $segar->email_baru = null;
            $segar->email_verified_at = now();
            $segar->save();
        });

        $user->refresh();

        $this->kirimPemberitahuanEmailLama($emailLama, $emailBaru);

        return ApiResponse::success(
            ['email' => $user->email, 'email_baru' => null],
            'Email berhasil diganti.',
        );
    }

    /**
     * POST /api/v1/profil/batalkan-email-baru
     */
    public function batalkanEmailBaru(Request $request): JsonResponse
    {
        if (! config('app.otp_aktif')) {
            return $this->fiturNonaktif();
        }

        $user = $request->user();
        $emailBaru = $user->email_baru;

        if ($emailBaru !== null) {
            OtpEmail::untukEmail($emailBaru)
                ->where('keperluan', OtpEmail::KEPERLUAN_GANTI_EMAIL)
                ->whereNull('terpakai_at')
                ->get()
                ->each(fn (OtpEmail $otp) => $otp->hanguskan());
        }

        $user->email_baru = null;
        $user->save();

        return ApiResponse::success(
            ['email' => $user->email, 'email_baru' => null],
            'Email baru dibatalkan.',
        );
    }

    /**
     * Password saat ini wajib benar dan alamat tidak boleh dipakai akun lain,
     * termasuk alamat yang sedang menunggu verifikasi di akun lain.
     */
    private function pastikanBolehGantiEmail(Request $request, User $user): void
    {
        $passwordSaatIni = (string) $request->input('password_saat_ini', '');

        if ($passwordSaatIni === '' || ! Hash::check($passwordSaatIni, $user->password)) {
            throw new ApiException(
                'Password saat ini tidak cocok.',
                'PASSWORD_SAAT_INI_SALAH',
                422,
                [
                    'kode' => 'PASSWORD_SAAT_INI_SALAH',
                    'errors' => ['password_saat_ini' => ['Password saat ini tidak cocok.']],
                ],
            );
        }

        $emailBaru = mb_strtolower(trim((string) $request->input('email')));

        $sudahDipakai = User::where('id_user', '!=', $user->id_user)
            ->where(function (Builder $query) use ($emailBaru): void {
                $query->whereRaw('LOWER(email) = ?', [$emailBaru])
                    ->orWhereRaw('LOWER(email_baru) = ?', [$emailBaru]);
            })
            ->exists();

        if ($sudahDipakai) {
            throw new ApiException(
                'Email ini sudah dipakai akun lain.',
                'EMAIL_SUDAH_DIPAKAI',
                422,
                [
                    'kode' => 'EMAIL_SUDAH_DIPAKAI',
                    'errors' => ['email' => ['Email ini sudah dipakai akun lain.']],
                ],
            );
        }
    }

    /**
     * Pemberitahuan ke alamat lama; kegagalan kirim cukup dicatat, perubahan
     * email tetap berlaku.
     */
    private function kirimPemberitahuanEmailLama(string $emailLama, string $emailBaru): void
    {
        try {
            Mail::to($emailLama)->send(new EmailBergantiMail($emailLama, $emailBaru));
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim pemberitahuan email lama', [
                'email_lama' => $emailLama,
                'error' => $e->getMessage(),
            ]);
        }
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
