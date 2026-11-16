<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['id_user', 'nama', 'no_hp', 'alamat'])]
class Pelanggan extends Model
{
    protected $table = 'tb_pelanggan';

    protected $primaryKey = 'id_pelanggan';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function mobil(): HasMany
    {
        return $this->hasMany(Mobil::class, 'id_pelanggan', 'id_pelanggan');
    }

    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'id_pelanggan', 'id_pelanggan');
    }

    public function tidakDatang30Hari(): int
    {
        return $this->pesanan()->whereNotNull('tidak_datang_at')->whereNull('dimaafkan_at')
            ->where('tidak_datang_at', '>=', now()->subDays(30))->count();
    }

    public function diblokirSampai(): ?Carbon
    {
        $waktu = $this->pesanan()->whereNotNull('tidak_datang_at')->whereNull('dimaafkan_at')
            ->where('tidak_datang_at', '>=', now()->subDays(60))
            ->orderBy('tidak_datang_at')->pluck('tidak_datang_at')
            ->map(fn ($nilai) => Carbon::parse($nilai));
        $batas = null;
        foreach ($waktu as $i => $tanggal) {
            if ($i >= 2 && $waktu[$i - 2]->greaterThanOrEqualTo($tanggal->copy()->subDays(30))) {
                $akhir = $tanggal->copy()->addDays(30);
                if ($akhir->isFuture()) {
                    $batas = $akhir;
                }
            }
        }

        return $batas;
    }
}
