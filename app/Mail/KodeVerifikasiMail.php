<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email berisi kode verifikasi. Kode asli hanya ada di sini dan di hash database.
 */
class KodeVerifikasiMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $kode,
        public string $keperluan,
        public ?string $nama = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kode Verifikasi PMM AutoCare');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.kode-verifikasi',
            text: 'emails.kode-verifikasi-teks',
            with: [
                'kode' => $this->kode,
                'keperluan' => $this->keperluan,
                'nama' => $this->nama,
                'kedaluwarsaMenit' => (int) config('app.otp_kedaluwarsa_menit'),
                'keperluanTeks' => match ($this->keperluan) {
                    'daftar' => 'verifikasi akun baru',
                    'reset_password' => 'mengatur ulang password',
                    'ganti_email' => 'mengganti email akun',
                    default => 'verifikasi email',
                },
            ],
        );
    }

    /**
     * @return array<int, mixed>
     */
    public function attachments(): array
    {
        return [];
    }
}
