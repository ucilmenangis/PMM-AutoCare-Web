<?php

namespace App\Models;

use App\Models\Concerns\MenungguPersetujuan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['id_pesanan', 'id_layanan', 'jumlah', 'harga_jasa', 'subtotal', 'alasan', 'status_persetujuan', 'jenis_persetujuan', 'batas_jawab_at', 'diingatkan_at', 'diputuskan_at', 'ditolak_otomatis', 'dicatat_admin', 'alasan_pelanggan', 'ditanggung_bengkel', 'alasan_ditanggung', 'kerusakan_lain'])]
class DetailLayanan extends Model
{
    use MenungguPersetujuan;

    protected $table = 'tb_detail_layanan';

    protected $primaryKey = 'id_detail';

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'harga_jasa' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'ditanggung_bengkel' => 'boolean',
            'kerusakan_lain' => 'boolean',
        ];
    }

    public function namaItem(): string
    {
        return $this->layanan?->nama_layanan ?? 'Jasa';
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function layanan(): BelongsTo
    {
        return $this->belongsTo(JenisLayanan::class, 'id_layanan', 'id_layanan');
    }
}
