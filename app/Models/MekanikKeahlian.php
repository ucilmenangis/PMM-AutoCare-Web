<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Satu baris keahlian milik mekanik; satu mekanik bisa punya beberapa baris,
 * jadi keahlian tidak disimpan di tabel mekanik.
 */
#[Fillable(['id_mekanik', 'keahlian'])]
class MekanikKeahlian extends Model
{
    protected $table = 'tb_mekanik_keahlian';

    protected $primaryKey = 'id_mekanik_keahlian';

    /**
     * Keahlian yang sedang dipakai mekanik (yang belum dihapus), untuk saran input
     * dan pilihan kategori layanan.
     *
     * @return Collection<int, string>
     */
    public static function kosakata(): Collection
    {
        return static::query()
            ->whereHas('mekanik')
            ->distinct()
            ->orderBy('keahlian')
            ->pluck('keahlian');
    }

    public function mekanik(): BelongsTo
    {
        return $this->belongsTo(Mekanik::class, 'id_mekanik', 'id_mekanik');
    }
}
