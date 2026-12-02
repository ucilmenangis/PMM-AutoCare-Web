<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'kode_pembelian',
    'id_pemasok',
    'tanggal',
    'status_bayar',
    'jatuh_tempo',
    'dibayar_at',
    'total',
    'dicatat_oleh',
    'catatan',
    'dibatalkan_at',
    'alasan_batal',
])]
class Pembelian extends Model
{
    public const STATUS_TUNAI = 'tunai';

    public const STATUS_UTANG = 'utang';

    /** Harga beli bisa di bawah harga jual, jadi batasnya terpisah dari Sparepart. */
    public const HARGA_BELI_MIN = 1;

    public const HARGA_BELI_MAKS = 100000000;

    /** Batas baris item dalam satu nota pembelian. */
    public const MAKS_BARIS = 20;

    protected $table = 'tb_pembelian';

    protected $primaryKey = 'id_pembelian';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'jatuh_tempo' => 'date',
            'dibayar_at' => 'datetime',
            'dibatalkan_at' => 'datetime',
            'total' => 'decimal:2',
        ];
    }

    public function pemasok(): BelongsTo
    {
        return $this->belongsTo(Pemasok::class, 'id_pemasok', 'id_pemasok');
    }

    public function detail(): HasMany
    {
        return $this->hasMany(PembelianDetail::class, 'id_pembelian', 'id_pembelian');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_user');
    }

    public function sudahDibatalkan(): bool
    {
        return $this->dibatalkan_at !== null;
    }

    public function belumLunas(): bool
    {
        return $this->status_bayar === self::STATUS_UTANG
            && $this->dibayar_at === null
            && ! $this->sudahDibatalkan();
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereNull('dibatalkan_at');
    }

    public function scopeBelumLunas(Builder $query): Builder
    {
        return $query->where('status_bayar', self::STATUS_UTANG)
            ->whereNull('dibayar_at')
            ->whereNull('dibatalkan_at');
    }
}
