<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'id_sparepart',
    'jenis',
    'jumlah',
    'stok_sebelum',
    'stok_sesudah',
    'sumber',
    'id_sumber',
    'keterangan',
    'dicatat_oleh',
    'waktu',
])]
class GerakanStok extends Model
{
    public const JENIS_MASUK = 'masuk';

    public const JENIS_KELUAR = 'keluar';

    public const JENIS_KOREKSI = 'koreksi';

    public const SUMBER_PEMBELIAN = 'pembelian';

    public const SUMBER_PESANAN = 'pesanan';

    public const SUMBER_KOREKSI = 'koreksi';

    /** Kartu stok: satu baris untuk setiap perubahan stok sparepart. */
    protected $table = 'tb_gerakan_stok';

    protected $primaryKey = 'id_gerakan';

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'stok_sebelum' => 'integer',
            'stok_sesudah' => 'integer',
            'waktu' => 'datetime',
        ];
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class, 'id_sparepart', 'id_sparepart');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_user');
    }
}
