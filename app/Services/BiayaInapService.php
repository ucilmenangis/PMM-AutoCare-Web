<?php

namespace App\Services;

use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;

class BiayaInapService
{
    public function perbarui(Pesanan $pesanan): void
    {
        DB::transaction(function () use ($pesanan): void {
            $segar = Pesanan::whereKey($pesanan->id_pesanan)->lockForUpdate()->firstOrFail();
            if ($segar->status !== Pesanan::STATUS_SIAP_DICEK || $segar->siap_dicek_at === null) {
                return;
            }
            $batas = $segar->siap_dicek_at->copy()->addDays((int) config('app.batas_ambil_hari'));
            $hari = max(0, (int) floor(($batas->diffInSeconds(now(), false)) / 86400));
            $hari = max($hari, $segar->hari_inap);
            $denda = $hari * (int) config('app.denda_inap_per_hari');
            $segar->update([
                'batas_ambil_at' => $batas,
                'hari_inap' => $hari,
                'denda_inap' => $denda,
                'total_biaya' => (float) $segar->total_biaya - (float) $segar->denda_inap + $denda,
            ]);
            $usia = (int) floor($segar->siap_dicek_at->diffInSeconds(now(), false) / 86400);
            foreach ([1 => 'pengingat_ambil_1_at', 2 => 'pengingat_ambil_2_at'] as $hariPengingat => $kolom) {
                if ($usia >= $hariPengingat && $segar->{$kolom} === null) {
                    $this->ingatkan($segar, $kolom, 'Pengingat Ambil Mobil');
                }
            }
            if ($hari > 0 && $segar->pengingat_biaya_inap_at === null) {
                $this->ingatkan($segar, 'pengingat_biaya_inap_at', 'Biaya Inap Berjalan');
            }
        });
    }

    private function ingatkan(Pesanan $pesanan, string $kolom, string $judul): void
    {
        $pesanan->forceFill([$kolom => now()])->save();
        $pesanan->notifikasi()->create([
            'judul' => $judul,
            'pesan' => "Mobil untuk pesanan {$pesanan->kode_pesanan} siap dicek.",
            'waktu_kirim' => now(),
            'dibaca' => false,
        ]);
    }
}
