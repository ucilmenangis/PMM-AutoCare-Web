<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu pengiriman kode verifikasi email. Kode asli tidak disimpan, hanya hash.
 * Baris di tabel ini juga menjadi dasar semua batas kirim (§ 3.1, § 3.6).
 */
#[Fillable([
    'id_user',
    'email',
    'keperluan',
    'kode_hash',
    'kedaluwarsa_at',
    'percobaan',
    'terpakai_at',
    'diminta_ip',
])]
class OtpEmail extends Model
{
    public const KEPERLUAN_DAFTAR = 'daftar';

    public const KEPERLUAN_RESET = 'reset_password';

    public const KEPERLUAN_GANTI_EMAIL = 'ganti_email';

    /**
     * @var list<string>
     */
    public const KEPERLUAN = [
        self::KEPERLUAN_DAFTAR,
        self::KEPERLUAN_RESET,
        self::KEPERLUAN_GANTI_EMAIL,
    ];

    protected $table = 'tb_otp_email';

    protected $primaryKey = 'id_otp';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kedaluwarsa_at' => 'datetime',
            'terpakai_at' => 'datetime',
            'percobaan' => 'integer',
        ];
    }

    /**
     * Kode yang masih bisa dipakai: belum terpakai dan belum kedaluwarsa.
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereNull('terpakai_at')->where('kedaluwarsa_at', '>', now());
    }

    /**
     * Alamat email selalu dibandingkan dalam huruf kecil.
     */
    public function scopeUntukEmail(Builder $query, string $email): Builder
    {
        return $query->where('email', mb_strtolower(trim($email)));
    }

    /**
     * Nonaktifkan kode: dipakai saat kode baru dikirim, batas percobaan habis,
     * atau pelanggan membatalkan permintaan.
     */
    public function hanguskan(): void
    {
        if ($this->terpakai_at === null) {
            $this->terpakai_at = now();
            $this->save();
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }
}
