<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hasil tes mekanik sebelum mobil diserahkan ke pelanggan. */
#[Fillable(['id_pesanan', 'id_mekanik', 'putaran', 'keluhan_teratasi', 'uji_jalan', 'cek_keselamatan', 'catatan', 'dicatat_oleh', 'waktu'])]
class TesAkhir extends Model
{
    protected $table = 'tb_tes_akhir';

    protected $primaryKey = 'id_tes';

    protected function casts(): array
    {
        return [
            'putaran' => 'integer',
            'keluhan_teratasi' => 'boolean',
            'uji_jalan' => 'boolean',
            'cek_keselamatan' => 'boolean',
            'waktu' => 'datetime',
        ];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function mekanik(): BelongsTo
    {
        return $this->belongsTo(Mekanik::class, 'id_mekanik', 'id_mekanik')->withTrashed();
    }

    public function dicatatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_user');
    }
}
