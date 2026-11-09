<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['id_pesanan', 'id_sparepart', 'jumlah', 'harga', 'subtotal', 'alasan', 'status_persetujuan', 'batas_jawab_at', 'diingatkan_at', 'diputuskan_at', 'ditolak_otomatis'])]
class DetailSparepart extends Model
{
    public const PERSETUJUAN_DISETUJUI = 'disetujui';

    public const PERSETUJUAN_MENUNGGU = 'menunggu';

    public const PERSETUJUAN_DITOLAK = 'ditolak';

    protected $table = 'tb_detail_sparepart';

    protected $primaryKey = 'id_detail';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status_persetujuan' => self::PERSETUJUAN_DISETUJUI,
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'harga' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'diputuskan_at' => 'datetime',
            'batas_jawab_at' => 'datetime',
            'diingatkan_at' => 'datetime',
            'ditolak_otomatis' => 'boolean',
        ];
    }

    /** Hanya baris yang masuk tagihan dan sudah mengurangi stok. */
    public function scopeDisetujui(Builder $query): Builder
    {
        return $query->where('status_persetujuan', self::PERSETUJUAN_DISETUJUI);
    }

    public function menungguPersetujuan(): bool
    {
        return $this->status_persetujuan === self::PERSETUJUAN_MENUNGGU;
    }

    /** Sudah melewati batas jawab pelanggan. */
    public function lewatBatasJawab(): bool
    {
        return $this->batas_jawab_at !== null && $this->batas_jawab_at->isPast();
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class, 'id_sparepart', 'id_sparepart');
    }
}
