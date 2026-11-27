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

    public const JENIS_ESTIMASI = 'estimasi_awal';

    public const JENIS_TAMBAHAN = 'tambahan';

    public function initializeMenungguPersetujuan(): void
    {
        $this->attributes['status_persetujuan'] ??= self::PERSETUJUAN_DISETUJUI;
        $this->mergeCasts([
            'batas_jawab_at' => 'datetime',
            'diingatkan_at' => 'datetime',
            'diputuskan_at' => 'datetime',
            'ditolak_otomatis' => 'boolean',
            'dicatat_admin' => 'boolean',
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

    public function scopeEstimasi(Builder $query): Builder
    {
        return $query->where('jenis_persetujuan', self::JENIS_ESTIMASI);
    }

    public function menungguPersetujuan(): bool
    {
        return $this->status_persetujuan === self::PERSETUJUAN_MENUNGGU;
    }

    /** Baris yang dicatat admin setelah mobil diperiksa, bukan pilihan pelanggan. */
    public function estimasiAwal(): bool
    {
        return $this->jenis_persetujuan === self::JENIS_ESTIMASI;
    }

    /** Menit sejak baris dibuat sampai pengingat dikirim. */
    public function menitPengingat(): int
    {
        return $this->estimasiAwal()
            ? (int) config('app.persetujuan_estimasi_pengingat_menit')
            : (int) config('app.persetujuan_pengingat_menit');
    }

    public function sudahWaktunyaDiingatkan(): bool
    {
        return $this->created_at !== null
            && $this->created_at->copy()->addMinutes($this->menitPengingat())->isPast();
    }

    /**
     * Sudah melewati batas jawab. Hanya estimasi awal yang punya batas; tambahan
     * saat dikerjakan ditahan sampai pelanggan atau admin menjawab.
     */
    public function lewatBatasJawab(): bool
    {
        return $this->estimasiAwal() && $this->batas_jawab_at !== null && $this->batas_jawab_at->isPast();
    }

    /** Nama yang ditampilkan ke pelanggan, misalnya "Busi Iridium" atau "Servis Rem". */
    abstract public function namaItem(): string;
}
