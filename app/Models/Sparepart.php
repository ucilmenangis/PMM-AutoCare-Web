<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'satuan', 'harga', 'harga_beli', 'stok', 'stok_minimal'])]
class Sparepart extends Model
{
    /** Batas masuk akal untuk bengkel, bukan batas tipe kolom database. */
    public const HARGA_MIN = 10000;

    public const HARGA_MAKS = 100000000;

    public const STOK_MAKS = 10000;

    /** Batas jumlah pemakaian per pencatatan di nota pesanan. */
    public const JUMLAH_PAKAI_MAKS = 50;

    protected $table = 'tb_sparepart';

    protected $primaryKey = 'id_sparepart';

    protected function casts(): array
    {
        return [
            'harga' => 'decimal:2',
            'harga_beli' => 'decimal:2',
            'stok' => 'integer',
            'stok_minimal' => 'integer',
        ];
    }

    /**
     * Normalkan nama untuk perbandingan duplikat di lapisan validasi; "Oli Mesin" dan
     * "  oli mesin " dianggap satu nama.
     */
    public static function normalkanNama(?string $nama): string
    {
        return mb_strtolower(trim((string) $nama), 'UTF-8');
    }

    public function detailSparepart(): HasMany
    {
        return $this->hasMany(DetailSparepart::class, 'id_sparepart', 'id_sparepart');
    }

    public function gerakanStok(): HasMany
    {
        return $this->hasMany(GerakanStok::class, 'id_sparepart', 'id_sparepart');
    }
}
