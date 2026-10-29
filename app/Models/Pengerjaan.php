<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['id_pesanan', 'id_mekanik', 'peran', 'dicatat_oleh', 'waktu_mulai', 'waktu_selesai', 'dilepas_at', 'catatan'])]
class Pengerjaan extends Model
{
    public const PERAN_PENANGGUNG_JAWAB = 'penanggung_jawab';

    public const PERAN_PEMBANTU = 'pembantu';

    /** Batas mekanik per mobil: satu penanggung jawab dan dua pembantu. */
    public const MEKANIK_PER_MOBIL_MAKS = 3;

    /**
     * Mewakili penugasan mekanik + progres servis. Seluruh baris di sini
     * dicatat admin (dicatat_oleh), karena mekanik tidak punya akun.
     */
    protected $table = 'tb_pengerjaan';

    protected $primaryKey = 'id_pengerjaan';

    /** @var array<string, mixed> */
    protected $attributes = [
        'peran' => self::PERAN_PENANGGUNG_JAWAB,
    ];

    protected function casts(): array
    {
        return [
            'waktu_mulai' => 'datetime',
            'waktu_selesai' => 'datetime',
            'dilepas_at' => 'datetime',
        ];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    /**
     * Mekanik yang ditugaskan.
     *
     * PENTING — withTrashed() bersifat WAJIB, bukan pilihan:
     * mekanik memakai soft delete, sehingga tanpa withTrashed() relasi ini
     * mengembalikan null untuk mekanik yang sudah resign. Akibatnya nama
     * mekanik hilang dari riwayat pengerjaan admin, riwayat status di
     * aplikasi mobile, dan nota pelanggan lama.
     */
    public function mekanik(): BelongsTo
    {
        return $this->belongsTo(Mekanik::class, 'id_mekanik', 'id_mekanik')->withTrashed();
    }

    /**
     * Penugasan yang pesanannya masih berjalan (diterima/dikerjakan) dan mekaniknya belum dilepas.
     */
    public function scopeTugasBerjalan(Builder $query): Builder
    {
        return $query->whereNull('dilepas_at')->whereHas('pesanan', function ($q) {
            $q->whereIn('status', [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN]);
        });
    }

    /** Penugasan yang masih berlaku untuk pesanan ini (belum dilepas). */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereNull('dilepas_at');
    }

    public function penanggungJawab(): bool
    {
        return $this->peran === self::PERAN_PENANGGUNG_JAWAB;
    }

    public function dicatatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_user');
    }
}
