<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Status persetujuan pelanggan untuk jasa dan sparepart yang ditambah saat
 * pesanan dikerjakan. Dipakai DetailLayanan dan DetailSparepart.
 */
trait MenungguPersetujuan
{
    public const PERSETUJUAN_DISETUJUI = 'disetujui';

    public const PERSETUJUAN_MENUNGGU = 'menunggu';

    public const PERSETUJUAN_DITOLAK = 'ditolak';

    public function initializeMenungguPersetujuan(): void
    {
        $this->attributes['status_persetujuan'] ??= self::PERSETUJUAN_DISETUJUI;
        $this->mergeCasts([
            'batas_jawab_at' => 'datetime',
            'diingatkan_at' => 'datetime',
            'diputuskan_at' => 'datetime',
            'ditolak_otomatis' => 'boolean',
        ]);
    }

    /** Hanya baris yang masuk tagihan. */
    public function scopeDisetujui(Builder $query): Builder
    {
        return $query->where('status_persetujuan', self::PERSETUJUAN_DISETUJUI);
    }

    public function scopeMenunggu(Builder $query): Builder
    {
        return $query->where('status_persetujuan', self::PERSETUJUAN_MENUNGGU);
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

    /** Nama yang ditampilkan ke pelanggan, misalnya "Busi Iridium" atau "Servis Rem". */
    abstract public function namaItem(): string;
}
