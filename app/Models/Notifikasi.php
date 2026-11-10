<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['id_pesanan', 'judul', 'jenis', 'dedupe_key', 'pesan', 'data', 'waktu_kirim', 'dibaca', 'dibaca_at'])]
class Notifikasi extends Model
{
    /** Jenis notifikasi peristiwa deadline. */
    public const JENIS_WARNING = 'deadline_warning';

    public const JENIS_OVERDUE = 'deadline_overdue';

    public const JENIS_RESCHEDULED = 'deadline_rescheduled';

    public const JENIS_PERSETUJUAN_SPAREPART = 'persetujuan_sparepart';

    public const JENIS_PERSETUJUAN_JASA = 'persetujuan_jasa';

    public const JENIS_PEMBAYARAN_LUNAS = 'pembayaran_lunas';

    /**
     * Notifikasi tidak menyimpan `id_user`; kepemilikan diturunkan dari pesanan induk,
     * jadi scoping pelanggan selalu lewat relasi pesanan.
     */
    protected $table = 'tb_notifikasi';

    protected $primaryKey = 'id_notifikasi';

    protected function casts(): array
    {
        return [
            'waktu_kirim' => 'datetime',
            'dibaca' => 'boolean',
            'dibaca_at' => 'datetime',
            'data' => 'array',
        ];
    }

    /**
     * Kunci idempotensi: satu peristiwa per versi deadline hanya menghasilkan satu
     * notifikasi walau scheduler berjalan berulang.
     */
    public static function dedupeKey(int $idPesanan, int $versi, string $jenis): string
    {
        return "pesanan-{$idPesanan}-v{$versi}-{$jenis}";
    }

    public function scopeUntukPelanggan(Builder $query, int $idPelanggan): Builder
    {
        return $query->whereHas(
            'pesanan',
            fn (Builder $q) => $q->where('id_pelanggan', $idPelanggan)
        );
    }

    public function scopeBelumDibaca(Builder $query): Builder
    {
        return $query->where('dibaca', false);
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }
}
