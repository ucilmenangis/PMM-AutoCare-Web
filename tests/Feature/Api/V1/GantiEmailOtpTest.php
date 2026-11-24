<?php

namespace Tests\Feature\Api\V1;

use App\Mail\EmailBergantiMail;
use App\Mail\KodeVerifikasiMail;
use App\Models\OtpEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Ganti email lewat OTP: alamat baru ditahan di tb_user.email_baru sampai
 * kode di alamat itu benar (PRD_VERIFIKASI_OTP_EMAIL.md § 3.4).
 */
class GantiEmailOtpTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.otp_aktif' => true]);
        Mail::fake();

        $this->user = User::factory()->pelanggan()->create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
        ]);

        $this->user->pelanggan->update([
            'nama' => 'Budi Santoso',
            'no_hp' => '081234567890',
            'alamat' => 'Jl. Melati No. 12',
        ]);

        $this->actingAs($this->user);
    }

    public function test_email_baru_ditahan_sampai_diverifikasi(): void
    {
        $this->putJson('/api/v1/profil', $this->dataProfil('budi.baru@example.com'))
            ->assertOk()
            ->assertJsonPath('data.email', 'budi@example.com')
            ->assertJsonPath('data.email_baru', 'budi.baru@example.com')
            ->assertJsonPath('data.menunggu_verifikasi', true);

        $segar = $this->user->fresh();
        $this->assertSame('budi@example.com', $segar->email);
        $this->assertSame('budi.baru@example.com', $segar->email_baru);

        Mail::assertSent(
            KodeVerifikasiMail::class,
            fn (KodeVerifikasiMail $mail) => $mail->hasTo('budi.baru@example.com'),
        );
    }

    public function test_ganti_email_tanpa_password_saat_ini_ditolak(): void
    {
        $data = $this->dataProfil('budi.baru@example.com');
        unset($data['password_saat_ini']);

        $this->putJson('/api/v1/profil', $data)
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'PASSWORD_SAAT_INI_SALAH');

        $this->assertNull($this->user->fresh()->email_baru);
        Mail::assertNothingSent();
    }

    public function test_password_saat_ini_salah_ditolak(): void
    {
        $this->putJson('/api/v1/profil', $this->dataProfil('budi.baru@example.com', 'salah-password'))
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'PASSWORD_SAAT_INI_SALAH');
    }

    public function test_email_milik_akun_lain_ditolak(): void
    {
        User::factory()->pelanggan()->create(['email' => 'siti@example.com']);

        $this->putJson('/api/v1/profil', $this->dataProfil('siti@example.com'))
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'EMAIL_SUDAH_DIPAKAI');
    }

    public function test_email_yang_sedang_menunggu_di_akun_lain_ditolak(): void
    {
        User::factory()->pelanggan()->create([
            'email' => 'siti@example.com',
            'email_baru' => 'menunggu@example.com',
        ]);

        $this->putJson('/api/v1/profil', $this->dataProfil('menunggu@example.com'))
            ->assertStatus(422)
            ->assertJsonPath('data.kode', 'EMAIL_SUDAH_DIPAKAI');
    }

    public function test_verifikasi_email_mengganti_email_dan_mengirim_pemberitahuan(): void
    {
        $this->user->createToken('mobile');

        $this->putJson('/api/v1/profil', $this->dataProfil('budi.baru@example.com'))->assertOk();

        $kode = $this->kodeTerakhir('budi.baru@example.com');

        $this->actingAs($this->user)
            ->postJson('/api/v1/profil/verifikasi-email', ['kode' => $kode])
            ->assertOk()
            ->assertJsonPath('data.email', 'budi.baru@example.com')
            ->assertJsonPath('data.email_baru', null);

        $segar = $this->user->fresh();
        $this->assertSame('budi.baru@example.com', $segar->email);
        $this->assertNull($segar->email_baru);
        $this->assertNotNull($segar->email_verified_at);

        // Token yang sedang dipakai tidak dicabut.
        $this->assertSame(1, $segar->tokens()->count());

        Mail::assertSent(
            EmailBergantiMail::class,
            fn (EmailBergantiMail $mail) => $mail->hasTo('budi@example.com')
                && $mail->emailBaru === 'budi.baru@example.com',
        );
    }

    public function test_batalkan_email_baru_mengosongkan_dan_menghanguskan_kode(): void
    {
        $this->putJson('/api/v1/profil', $this->dataProfil('budi.baru@example.com'))->assertOk();

        $this->actingAs($this->user)
            ->postJson('/api/v1/profil/batalkan-email-baru')
            ->assertOk()
            ->assertJsonPath('data.email_baru', null);

        $this->assertNull($this->user->fresh()->email_baru);
        $this->assertSame(
            0,
            OtpEmail::where('keperluan', 'ganti_email')->whereNull('terpakai_at')->count(),
        );
    }

    public function test_email_sama_tidak_memicu_otp(): void
    {
        $data = $this->dataProfil('budi@example.com');
        unset($data['password_saat_ini']);

        $this->putJson('/api/v1/profil', $data)
            ->assertOk()
            ->assertJsonPath('message', 'Profil diperbarui');

        $this->assertNull($this->user->fresh()->email_baru);
        Mail::assertNothingSent();
    }

    public function test_profil_menampilkan_email_baru_yang_menunggu(): void
    {
        $this->user->forceFill(['email_baru' => 'budi.baru@example.com'])->save();

        $this->actingAs($this->user)
            ->getJson('/api/v1/profil')
            ->assertOk()
            ->assertJsonPath('data.email_baru', 'budi.baru@example.com');
    }

    public function test_ganti_email_dibatasi_per_hari(): void
    {
        foreach (['satu@example.com', 'dua@example.com', 'tiga@example.com'] as $email) {
            $this->putJson('/api/v1/profil', $this->dataProfil($email))->assertOk();
        }

        $this->putJson('/api/v1/profil', $this->dataProfil('empat@example.com'))
            ->assertStatus(429)
            ->assertJsonPath('data.kode', 'OTP_BATAS_KIRIM');

        $this->assertSame('tiga@example.com', $this->user->fresh()->email_baru);
    }

    /**
     * @return array<string, string>
     */
    private function dataProfil(string $email, string $passwordSaatIni = 'password'): array
    {
        return [
            'nama' => 'Budi Santoso',
            'email' => $email,
            'no_hp' => '081234567890',
            'alamat' => 'Jl. Melati No. 12',
            'password_saat_ini' => $passwordSaatIni,
        ];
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
