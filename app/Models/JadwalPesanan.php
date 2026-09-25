<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'id_pesanan',
    'versi',
    'target_selesai_at',
    'red_threshold_minutes',
    'berlaku_mulai_at',
    'berlaku_sampai_at',
    'jenis_perubahan',
    'alasan',
    'idempotency_key',
    'dibuat_oleh',
])]
class JadwalPesanan extends Model
{
    /**
     * Riwayat versi deadline servis.
     *
     * Satu baris = satu versi deadline. Versi lama tidak dihapus, hanya
     * ditutup lewat `berlaku_sampai_at`, sehingga penetapan dan reschedule
     * dapat diaudit dan notifikasi versi lama tidak terulang.
     */
    public const JENIS_INITIAL = 'initial';

    public const JENIS_RESCHEDULE = 'reschedule';

    public const JENIS_MANUAL = 'manual_correction';

    protected $table = 'tb_jadwal_pesanan';

    protected $primaryKey = 'id_jadwal';

    protected function casts(): array
    {
        return [
            'versi' => 'integer',
            'target_selesai_at' => 'datetime',
            'red_threshold_minutes' => 'integer',
            'berlaku_mulai_at' => 'datetime',
            'berlaku_sampai_at' => 'datetime',
        ];
    }

    /** Versi yang sedang berlaku (belum ditutup). */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereNull('berlaku_sampai_at');
    }

    public function scopeUrutVersi(Builder $query): Builder
    {
        return $query->orderBy('versi');
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_user');
    }

    /**
     * Ambang merah versi ini: saat warning mulai berlaku.
     */
    public function redThresholdAt(): Carbon
    {
        return $this->target_selesai_at->copy()->subMinutes($this->red_threshold_minutes);
    }
}
