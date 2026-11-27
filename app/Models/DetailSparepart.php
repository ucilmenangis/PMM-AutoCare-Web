<?php

namespace App\Models;

use App\Models\Concerns\MenungguPersetujuan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['id_pesanan', 'id_sparepart', 'jumlah', 'harga', 'subtotal', 'alasan', 'status_persetujuan', 'jenis_persetujuan', 'batas_jawab_at', 'diingatkan_at', 'diputuskan_at', 'ditolak_otomatis', 'dicatat_admin', 'alasan_pelanggan', 'ditanggung_bengkel', 'alasan_ditanggung'])]
class DetailSparepart extends Model
{
    use MenungguPersetujuan;

    protected $table = 'tb_detail_sparepart';

    protected $primaryKey = 'id_detail';

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'harga' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'ditanggung_bengkel' => 'boolean',
        ];
    }

    public function namaItem(): string
    {
        return $this->sparepart?->nama ?? 'Sparepart';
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
