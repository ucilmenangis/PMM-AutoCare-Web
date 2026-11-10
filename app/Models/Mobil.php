<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['id_pelanggan', 'plat_nomor', 'merk', 'tipe', 'tahun'])]
class Mobil extends Model
{
    protected $table = 'tb_mobil';

    protected $primaryKey = 'id_mobil';

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
        ];
    }

    /** Pesanan yang masih berjalan ikut data mobil terbaru; pesanan lama tetap. */
    protected static function booted(): void
    {
        static::updated(function (Mobil $mobil): void {
            if ($mobil->wasChanged(['plat_nomor', 'merk', 'tipe'])) {
                $mobil->pesanan()->whereIn('status', Pesanan::STATUS_AKTIF)
                    ->update(['plat_nomor' => $mobil->plat_nomor, 'merk' => $mobil->merk, 'tipe' => $mobil->tipe]);
            }
        });
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class, 'id_pelanggan', 'id_pelanggan');
    }

    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'id_mobil', 'id_mobil');
    }
}
