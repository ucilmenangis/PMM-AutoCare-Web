<?php

namespace Database\Seeders;

use App\Models\MetodeBayar;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Isi tb_pembayaran untuk pesanan yang sudah selesai.
 *
 * Tanpa data di sini, `nonCashRatio` selalu 0 karena query-nya benar,
 * hanya tabelnya yang kosong (temuan BA #2). Seeder ini memberi campuran
 * tunai + transfer agar rasio menunjukkan angka nyata.
 */
class PembayaranSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('role', User::ROLE_ADMIN)->first();

        if ($admin === null) {
            return;
        }

        $metodeTunai = MetodeBayar::where('jenis', 'tunai')->first();
        $metodeTransfer = MetodeBayar::where('jenis', 'transfer')->first();
        $metodeGaransi = MetodeBayar::where('jenis', MetodeBayar::JENIS_GARANSI)->first();

        if ($metodeTunai === null || $metodeTransfer === null || $metodeGaransi === null) {
            return;
        }

        $pesananSelesai = Pesanan::where('status', Pesanan::STATUS_SELESAI)
            ->orderBy('id_pesanan')
            ->get();

        // Campur tunai + transfer supaya rasio non-tunai tidak selalu 0
        // dan tidak selalu 100%. Garansi Rp 0 memakai metode Garansi.
        foreach ($pesananSelesai as $i => $pesanan) {
            $metode = ($i % 3 === 1) ? $metodeTransfer : $metodeTunai;

            if ($pesanan->id_pesanan_asal !== null && (float) $pesanan->total_biaya === 0.0) {
                $metode = $metodeGaransi;
            }

            // Dibayar setengah jam setelah servis selesai (waktu riwayat
            // "selesai"), supaya laporan pendapatan per tanggal bayar realistis.
            $waktuSelesai = $pesanan->riwayatStatus()->where('status', Pesanan::STATUS_SELESAI)->value('waktu');

            Pembayaran::create([
                'id_pesanan' => $pesanan->id_pesanan,
                'id_metode' => $metode->id_metode,
                'jumlah' => $pesanan->total_biaya,
                'status_bayar' => Pembayaran::STATUS_LUNAS,
                'waktu_bayar' => $waktuSelesai === null ? now() : Carbon::parse($waktuSelesai)->addMinutes(30)->min(now()),
                'diverifikasi_oleh' => $admin->id_user,
                'catatan' => 'Pembayaran dicatat saat servis selesai.',
            ]);
        }
    }
}
