<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Mail\KodeVerifikasiMail;
use App\Models\OtpEmail;
use App\Models\User;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Aturan kode verifikasi email (PRD_VERIFIKASI_OTP_EMAIL.md § 3.1 dan § 3.6).
 *
 * Semua batas dihitung dari baris `tb_otp_email`, jadi hanya pengiriman yang
 * benar-benar terjadi yang menambah hitungan; percobaan gagal (validasi, email
 * sudah dipakai) tidak ikut memblokir pelanggan.
 */
class KodeVerifikasiService
{
    /**
     * Pastikan permintaan kirim masih boleh jalan, tanpa membuat atau mengirim apa pun.
     * Dipakai register agar akun tidak dibuat saat batas sudah tercapai.
     */
    public function pastikanBolehKirim(string $email, string $keperluan, ?User $user = null, ?string $ip = null, bool $cekJedaDaftarIp = false): void
    {
        $email = $this->normalkanEmail($email);
        $sekarang = now();

        if ($this->hitungHariIni() >= (int) config('app.otp_batas_kirim_harian')) {
            throw $this->batasKirim(
                'Kuota kirim kode hari ini sudah habis. Coba lagi besok atau hubungi bengkel.',
                'OTP_KUOTA_HABIS',
            );
        }

        if ($ip !== null) {
            $terkirimSejam = OtpEmail::where('diminta_ip', $ip)
                ->where('created_at', '>=', $sekarang->copy()->subHour())
                ->count();

            if ($terkirimSejam >= (int) config('app.otp_maks_per_jam_per_ip')) {
                throw $this->batasKirim(
                    'Terlalu banyak permintaan kode dari jaringan ini. Coba lagi nanti.',
                    'OTP_BATAS_KIRIM',
                );
            }

            if ($cekJedaDaftarIp && $keperluan === OtpEmail::KEPERLUAN_DAFTAR) {
                // Hanya jalur register; kirim ulang kode tidak boleh diblokir cooldown.
                $this->pastikanCooldownDaftar($ip, $sekarang);
            }
        }

        $terkirimSejamPerEmail = OtpEmail::untukEmail($email)
            ->where('created_at', '>=', $sekarang->copy()->subHour())
            ->count();

        if ($terkirimSejamPerEmail >= (int) config('app.otp_maks_per_jam')) {
            throw $this->batasKirim(
                'Terlalu banyak permintaan kode untuk email ini. Coba lagi nanti.',
                'OTP_BATAS_KIRIM',
            );
        }

        if ($user !== null && $keperluan === OtpEmail::KEPERLUAN_GANTI_EMAIL) {
            [$awal, $akhir] = WaktuBisnis::utcBounds(WaktuBisnis::tanggalHariIni());
            $terkirimHariIni = OtpEmail::where('id_user', $user->id_user)
                ->where('keperluan', OtpEmail::KEPERLUAN_GANTI_EMAIL)
                ->whereBetween('created_at', [$awal, $akhir])
                ->count();

            if ($terkirimHariIni >= (int) config('app.otp_maks_per_hari_per_user')) {
                throw $this->batasKirim(
                    'Batas ganti email hari ini sudah tercapai. Coba lagi besok.',
                    'OTP_BATAS_KIRIM',
                );
            }
        }

        $this->pastikanJeda($email, $keperluan, $sekarang);
    }

    /**
     * Kirim kode baru. Kode aktif lama untuk (email, keperluan) dihanguskan
     * sehingga hanya ada satu kode yang berlaku.
     */
    public function kirim(string $email, string $keperluan, ?User $user = null, ?string $ip = null, bool $cekJedaDaftarIp = false): OtpEmail
    {
        $email = $this->normalkanEmail($email);
        $this->pastikanBolehKirim($email, $keperluan, $user, $ip, $cekJedaDaftarIp);

        OtpEmail::untukEmail($email)
            ->where('keperluan', $keperluan)
            ->whereNull('terpakai_at')
            ->get()
            ->each(fn (OtpEmail $lama) => $lama->hanguskan());

        $kode = str_pad((string) random_int(0, 999999), (int) config('app.otp_panjang'), '0', STR_PAD_LEFT);

        $otp = OtpEmail::create([
            'id_user' => $user?->id_user,
            'email' => $email,
            'keperluan' => $keperluan,
            'kode_hash' => Hash::make($kode),
            'kedaluwarsa_at' => now()->addMinutes((int) config('app.otp_kedaluwarsa_menit')),
            'percobaan' => 0,
            'diminta_ip' => $ip,
        ]);

        try {
            Mail::to($email)->send(new KodeVerifikasiMail(
                kode: $kode,
                keperluan: $keperluan,
                nama: $user?->name,
            ));
        } catch (Throwable $e) {
            $otp->hanguskan();

            Log::error('Gagal mengirim kode verifikasi email', [
                'email' => $email,
                'keperluan' => $keperluan,
                'error' => $e->getMessage(),
            ]);

            throw new ApiException(
                'Kode gagal dikirim. Coba lagi beberapa saat lagi.',
                'OTP_GAGAL_KIRIM',
                503,
                ['kode' => 'OTP_GAGAL_KIRIM'],
            );
        }

        return $otp;
    }

    /**
     * Periksa kode dan tandai terpakai. Melempar ApiException dengan kode stabil
     * untuk semua kegagalan (salah, kedaluwarsa, terpakai, batas percobaan).
     */
    public function periksa(string $email, string $keperluan, string $kode): OtpEmail
    {
        $email = $this->normalkanEmail($email);

        $otp = OtpEmail::untukEmail($email)
            ->where('keperluan', $keperluan)
            ->latest('created_at')
            ->first();

        if ($otp === null) {
            throw $this->kodeGagal('OTP_KEDALUWARSA');
        }

        $hasil = DB::transaction(function () use ($otp, $kode): array {
            /** @var OtpEmail $segar */
            $segar = OtpEmail::whereKey($otp->id_otp)->lockForUpdate()->firstOrFail();
            $maks = (int) config('app.otp_maks_percobaan');

            if ($segar->terpakai_at !== null) {
                return ['gagal' => 'OTP_TERPAKAI'];
            }

            if ($segar->kedaluwarsa_at->isPast()) {
                return ['gagal' => 'OTP_KEDALUWARSA'];
            }

            if ($segar->percobaan >= $maks) {
                $segar->hanguskan();

                return ['gagal' => 'OTP_BATAS_PERCOBAAN'];
            }

            if (! Hash::check($kode, $segar->kode_hash)) {
                $segar->percobaan = $segar->percobaan + 1;
                $segar->save();

                if ($segar->percobaan >= $maks) {
                    $segar->hanguskan();

                    return ['gagal' => 'OTP_BATAS_PERCOBAAN'];
                }

                return ['gagal' => 'OTP_SALAH', 'sisa' => $maks - $segar->percobaan];
            }

            $segar->terpakai_at = now();
            $segar->save();

            return ['otp' => $segar];
        });

        if (isset($hasil['gagal'])) {
            throw $this->kodeGagal($hasil['gagal'], $hasil['sisa'] ?? null);
        }

        return $hasil['otp'];
    }

    /**
     * Jumlah kode terkirim hari ini menurut kalender bisnis (WIB).
     */
    public function hitungHariIni(): int
    {
        [$awal, $akhir] = WaktuBisnis::utcBounds(WaktuBisnis::tanggalHariIni());

        return OtpEmail::whereBetween('created_at', [$awal, $akhir])->count();
    }

    public function tersisaHariIni(): int
    {
        return max(0, (int) config('app.otp_batas_kirim_harian') - $this->hitungHariIni());
    }

    /**
     * Hapus kode yang kedaluwarsa dan kode terpakai lebih dari sehari;
     * dijadwalkan harian lewat `otp:bersihkan`.
     */
    public function bersihkanKedaluwarsa(): int
    {
        $batas = now()->subDay();

        return OtpEmail::where(function ($query) use ($batas) {
            $query->where('kedaluwarsa_at', '<', $batas)
                ->orWhere(function ($query) use ($batas) {
                    $query->whereNotNull('terpakai_at')->where('terpakai_at', '<', $batas);
                });
        })->delete();
    }

    public function normalkanEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Jeda 60 detik antar permintaan untuk (email, keperluan) yang sama.
     */
    private function pastikanJeda(string $email, string $keperluan, Carbon $sekarang): void
    {
        $terakhir = OtpEmail::untukEmail($email)
            ->where('keperluan', $keperluan)
            ->latest('created_at')
            ->first();

        if ($terakhir === null) {
            return;
        }

        $bolehPada = $terakhir->created_at->copy()->addSeconds((int) config('app.otp_jeda_detik'));

        if ($bolehPada->isFuture()) {
            $tunggu = max(1, (int) ceil($sekarang->diffInSeconds($bolehPada)));

            throw new ApiException(
                "Tunggu {$tunggu} detik sebelum meminta kode baru.",
                'OTP_TUNGGU',
                429,
                ['kode' => 'OTP_TUNGGU', 'tunggu_detik' => $tunggu],
            );
        }
    }

    /**
     * Cooldown 10 menit per IP, dicatat saat register sukses saja. Disimpan di
     * cache agar kirim ulang kode tidak memperpanjang/memblokir cooldown.
     */
    public function pastikanCooldownDaftar(string $ip, ?Carbon $sekarang = null): void
    {
        $sekarang ??= now();
        $bolehPada = Cache::get($this->kunciCooldownDaftar($ip));

        if (is_int($bolehPada) && $bolehPada > $sekarang->getTimestamp()) {
            $tunggu = max(1, $bolehPada - $sekarang->getTimestamp());

            throw new ApiException(
                "Tunggu {$tunggu} detik sebelum mendaftar lagi dari jaringan ini.",
                'OTP_BATAS_KIRIM',
                429,
                ['kode' => 'OTP_BATAS_KIRIM', 'tunggu_detik' => $tunggu],
            );
        }
    }

    /**
     * Tandai register sukses dari IP ini; daftar berikutnya menunggu 10 menit.
     */
    public function catatDaftarSukses(string $ip): void
    {
        $menit = (int) config('app.otp_jeda_daftar_per_ip_menit');

        Cache::put(
            $this->kunciCooldownDaftar($ip),
            now()->addMinutes($menit)->getTimestamp(),
            now()->addMinutes($menit),
        );
    }

    private function kunciCooldownDaftar(string $ip): string
    {
        return 'otp:daftar-ip:'.sha1($ip);
    }

    private function batasKirim(string $pesan, string $kode): ApiException
    {
        return new ApiException($pesan, $kode, 429, ['kode' => $kode]);
    }

    private function kodeGagal(string $kode, ?int $sisa = null): ApiException
    {
        return match ($kode) {
            'OTP_SALAH' => new ApiException(
                "Kode salah. Sisa percobaan {$sisa}.",
                'OTP_SALAH',
                422,
                ['kode' => 'OTP_SALAH', 'sisa_percobaan' => $sisa],
            ),
            'OTP_TERPAKAI' => new ApiException(
                'Kode ini sudah dipakai. Minta kirim ulang.',
                'OTP_TERPAKAI',
                422,
                ['kode' => 'OTP_TERPAKAI'],
            ),
            'OTP_KEDALUWARSA' => new ApiException(
                'Kode sudah kedaluwarsa. Minta kirim ulang.',
                'OTP_KEDALUWARSA',
                422,
                ['kode' => 'OTP_KEDALUWARSA'],
            ),
            default => new ApiException(
                'Terlalu banyak percobaan. Minta kode baru.',
                'OTP_BATAS_PERCOBAAN',
                422,
                ['kode' => 'OTP_BATAS_PERCOBAAN'],
            ),
        };
    }
}
