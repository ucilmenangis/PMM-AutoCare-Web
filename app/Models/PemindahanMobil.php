<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jejak pindah pemilik mobil bekas, dicatat admin setelah mengecek STNK. */
#[Fillable(['id_mobil', 'id_pelanggan_lama', 'id_pelanggan_baru', 'alasan', 'dipindah_oleh'])]
class PemindahanMobil extends Model
{
    protected $table = 'tb_pemindahan_mobil';

    protected $primaryKey = 'id_pemindahan';

    public function mobil(): BelongsTo
    {
        return $this->belongsTo(Mobil::class, 'id_mobil', 'id_mobil');
    }

    public function pelangganLama(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class, 'id_pelanggan_lama', 'id_pelanggan');
    }

    public function pelangganBaru(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class, 'id_pelanggan_baru', 'id_pelanggan');
    }
}
