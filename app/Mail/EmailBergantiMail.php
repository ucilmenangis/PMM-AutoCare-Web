<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Pemberitahuan ke alamat lama setelah email akun berhasil diganti; tidak
 * memuat kode atau tautan apa pun (hanya informasi keamanan).
 */
class EmailBergantiMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $emailLama,
        public string $emailBaru,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Email Akun PMM AutoCare Diganti');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.email-berganti',
            text: 'emails.email-berganti-teks',
            with: [
                'emailLama' => $this->emailLama,
                'emailBaru' => $this->emailBaru,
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
