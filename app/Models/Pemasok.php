<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'komisi_persen', 'no_hp', 'alamat', 'catatan', 'aktif'])]
class Pemasok extends Model
{
    /** Pemasok sparepart: bengkel atau toko tempat barang dibeli. */
    protected $table = 'tb_pemasok';

    protected $primaryKey = 'id_pemasok';

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'komisi_persen' => 'decimal:2',
        ];
    }

    /** Bandingkan nama tanpa beda huruf besar/kecil dan spasi berlebih. */
    public static function normalkanNama(?string $nama): string
    {
        return mb_strtolower(trim((string) $nama), 'UTF-8');
    }

    public function pembelian(): HasMany
    {
        return $this->hasMany(Pembelian::class, 'id_pemasok', 'id_pemasok');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }
}
