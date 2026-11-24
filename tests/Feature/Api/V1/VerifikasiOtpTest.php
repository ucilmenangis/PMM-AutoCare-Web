<?php

namespace Tests\Feature\Api\V1;

use App\Mail\KodeVerifikasiMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Verifikasi OTP lewat email: daftar, login, kirim ulang, lupa password, reset.
 * Semua test mengaktifkan flag `app.otp_aktif`; perilaku lama (flag mati) ada
 * di AuthTest dan ProfilTest.
 */
class VerifikasiOtpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.otp_aktif' => true]);
        Mail::fake();
    }

    public function test_daftar_mengirim_kode_tanpa_mengembalikan_token(): void
    {
        $this->postJson('/api/v1/auth/register', $this->dataDaftar())
            ->assertCreated()
            ->assertJsonPath('data.status', 'menunggu_verifikasi')
            ->assertJsonPath('data.email', 'budi@example.com')
            ->assertJsonMissingPath('data.token');

        $this->assertDatabaseHas('tb_user', [
            'email' => 'budi@example.com',
            'email_verified_at' => null,
        ]);

        Mail::assertSent(KodeVerifikasiMail::class, fn (KodeVerifikasiMail $mail) => $mail->hasTo('budi@example.com'));
    }

    public function test_login_ditolak_sebelum_email_terverifikasi(): void
    {
        $user = User::factory()->pelanggan()->unverified()->create(['email' => 'budi@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'password',
        ])->assertStatus(403)
            ->assertJsonPath('data.kode', 'EMAIL_BELUM_VERIFIKASI');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_kode_benar_menerbitkan_token_dan_mengisi_email_verified_at(): void
    {
        $this->daftar();

        $this->postJson('/api/v1/auth/verifikasi-otp', [
            'email' => 'budi@example.com',
            'kode' => $this->kodeTerakhir('budi@example.com'),
        ])->assertOk()
            ->assertJsonPath('message', 'Email berhasil diverifikasi')
            ->assertJsonPath('data.pelanggan.email', 'budi@example.com')
            ->assertJsonStructure(['data' => ['token']]);

        $user = User::where('email', 'budi@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(1, $user->tokens()->count());

        // Login berikutnya tidak lagi meminta kode.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ])->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_kode_salah_menampilkan_sisa_percobaan(): void
    {
        $this->daftar();

        $this->postJson('/api/v1/auth/verifikasi-otp', [
            'email' => 'budi@example.com',
            'kode' => '000000',
        ])->assertStatus(422)
            ->assertJsonPath('data.kode', 'OTP_SALAH')
            ->assertJsonPath('data.sisa_percobaan', 4);
    }

    public function test_lima_kali_salah_menghanguskan_kode(): void
    {
        $this->daftar();

        foreach (range(1, 4) as $percobaan) {
            $this->postJson('/api/v1/auth/verifikasi-otp', [
                'email' => 'budi@example.com',
                'kode' => '000000',
            ])->assertStatus(422)->assertJsonPath('data.kode', 'OTP_SALAH');
        }

        $this->postJson('/api/v1/auth/verifikasi-otp', [
            'email' => 'budi@example.com',
            'kode' => '000000',
        ])->assertStatus(422)->assertJsonPath('data.kode', 'OTP_BATAS_PERCOBAAN');

        // Kode sudah hangus: percobaan berikutnya ditolak, bukan dihitung ulang.
        $this->postJson('/api/v1/auth/verifikasi-otp', [
            'email' => 'budi@example.com',
            'kode' => '111111',
        ])->assertStatus(422)->assertJsonPath('data.kode', 'OTP_TERPAKAI');
    }

    public function test_kode_kedaluwarsa_setelah_sepuluh_menit(): void
    {
        $kode = $this->daftar();

        $this->travel(11)->minutes();

        $this->postJson('/api/v1/auth/verifikasi-otp', [
            'email' => 'budi@example.com',
            'kode' => $kode,
        ])->assertStatus(422)->assertJsonPath('data.kode', 'OTP_KEDALUWARSA');
    }

    public function test_kode_hanya_dapat_dipakai_sekali(): void
    {
        $kode = $this->daftar();

        $this->postJson('/api/v1/auth/verifikasi-otp', [
            'email' => 'budi@example.com',
            'kode' => $kode,
        ])->assertOk();

        $this->postJson('/api/v1/auth/verifikasi-otp', [
            'email' => 'budi@example.com',
            'kode' => $kode,
        ])->assertStatus(422)->assertJsonPath('data.kode', 'OTP_TERPAKAI');
    }

    public function test_kirim_ulang_dibatasi_enam_puluh_detik(): void
    {
        $this->daftar();

        $this->postJson('/api/v1/auth/kirim-ulang-otp', [
            'email' => 'budi@example.com',
            'keperluan' => 'daftar',
        ])->assertStatus(429)
            ->assertJsonPath('data.kode', 'OTP_TUNGGU')
            ->assertJsonStructure(['data' => ['tunggu_detik']]);
    }

    public function test_kirim_ulang_bekerja_setelah_jeda(): void
    {
        $this->daftar();

        $this->travel(61)->seconds();

        $this->postJson('/api/v1/auth/kirim-ulang-otp', [
            'email' => 'budi@example.com',
            'keperluan' => 'daftar',
        ])->assertOk()->assertJsonPath('data.keperluan', 'daftar');

        Mail::assertSent(KodeVerifikasiMail::class, 2);
    }

    public function test_kirim_ulang_untuk_email_tak_terdaftar_tidak_mengirim(): void
    {
        $this->postJson('/api/v1/auth/kirim-ulang-otp', [
            'email' => 'tidak-ada@example.com',
            'keperluan' => 'daftar',
        ])->assertOk();

        Mail::assertNothingSent();
    }

    public function test_kuota_harian_menolak_pengiriman_dan_tidak_membuat_akun(): void
    {
        config(['app.otp_batas_kirim_harian' => 1]);

        $this->daftar();
        $this->travel(11)->minutes();

        $this->postJson('/api/v1/auth/register', $this->dataDaftar('siti@example.com'))
            ->assertStatus(429)
            ->assertJsonPath('data.kode', 'OTP_KUOTA_HABIS');

        $this->assertDatabaseMissing('tb_user', ['email' => 'siti@example.com']);
    }

    public function test_cooldown_daftar_sepuluh_menit_per_ip(): void
    {
        $this->daftar();

        // IP sama (127.0.0.1), email berbeda: tetap ditolak cooldown.
        $this->postJson('/api/v1/auth/register', $this->dataDaftar('siti@example.com'))
            ->assertStatus(429)
            ->assertJsonPath('data.kode', 'OTP_BATAS_KIRIM');

        $this->assertDatabaseMissing('tb_user', ['email' => 'siti@example.com']);
    }

    public function test_lupa_password_email_tak_terdaftar_tetap_200_tanpa_email(): void
    {
        $this->postJson('/api/v1/auth/lupa-password', ['email' => 'tidak-ada@example.com'])
            ->assertOk()
            ->assertJsonPath('message', 'Kode dikirim bila email terdaftar. Periksa kotak masuk Anda.');

        Mail::assertNothingSent();
    }

    public function test_reset_password_mencabut_semua_token(): void
    {
        $user = User::factory()->pelanggan()->create(['email' => 'budi@example.com']);
        $user->createToken('mobile');
        $user->createToken('tablet');

        $this->postJson('/api/v1/auth/lupa-password', ['email' => 'budi@example.com'])->assertOk();

        $kode = $this->kodeTerakhir('budi@example.com');

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'budi@example.com',
            'kode' => $kode,
            'password' => 'passwordBaru123',
            'password_confirmation' => 'passwordBaru123',
        ])->assertOk()->assertJsonPath('message', 'Password berhasil diubah. Silakan masuk kembali.');

        $this->assertSame(0, $user->tokens()->count());
        $this->assertTrue(Hash::check('passwordBaru123', $user->fresh()->password));

        $this->postJson('/api/v1/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'passwordBaru123',
        ])->assertOk();
    }

    public function test_flag_mati_memakai_perilaku_lama(): void
    {
        config(['app.otp_aktif' => false]);

        $this->postJson('/api/v1/auth/register', $this->dataDaftar())
            ->assertCreated()
            ->assertJsonStructure(['data' => ['token', 'pelanggan']]);

        $this->postJson('/api/v1/auth/verifikasi-otp', [
            'email' => 'budi@example.com',
            'kode' => '123456',
        ])->assertNotFound()->assertJsonPath('data.kode', 'FITUR_NONAKTIF');

        Mail::assertNothingSent();
    }

    /**
     * @return array<string, string>
     */
    private function dataDaftar(string $email = 'budi@example.com'): array
    {
        return [
            'nama' => 'Budi Santoso',
            'email' => $email,
            'password' => 'rahasia123',
            'no_hp' => '081234567890',
            'alamat' => 'Jl. Melati No. 12',
        ];
    }

    /**
     * Daftar akun lalu kembalikan kode OTP yang dikirim.
     */
    private function daftar(): string
    {
        $this->postJson('/api/v1/auth/register', $this->dataDaftar())->assertCreated();

        return $this->kodeTerakhir('budi@example.com');
    }

    private function kodeTerakhir(string $email): string
    {
        $kode = null;

        Mail::assertSent(KodeVerifikasiMail::class, function (KodeVerifikasiMail $mail) use ($email, &$kode): bool {
            if ($mail->hasTo($email)) {
                $kode = $mail->kode;
            }

            return true;
        });

        $this->assertNotNull($kode, "Tidak ada kode terkirim ke {$email}.");

        return (string) $kode;
    }
}
