<?php

namespace Database\Seeders;

use App\Models\JenisLayanan;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\User;
use App\Support\WaktuBisnis;
use Illuminate\Database\Seeder;

/**
 * Pesanan demo: semua berstatus menunggu supaya admin bisa mencoba alur
 * verifikasi satu per satu saat demo. Satu mobil satu pesanan.
 */
class PesananSeeder extends Seeder
{
    private const EMAIL_PELANGGAN = [
        'budi@example.com',
        'siti@example.com',
        'rian@example.com',
        'agus@example.com',
    ];

    public function run(): void
    {
        $admin = User::where('role', User::ROLE_ADMIN)->first();
        $layanan = JenisLayanan::where('aktif', true)->orderBy('id_layanan')->get();

        if ($admin === null || $layanan->isEmpty()) {
            return;
        }

        $pelanggan = Pelanggan::query()
            ->with('mobil')
            ->whereHas('user', fn ($q) => $q->whereIn('email', self::EMAIL_PELANGGAN))
            ->orderBy('id_pelanggan')
            ->get();

        $hariIni = WaktuBisnis::hariIni()->toDateString();

        $slot = SlotJadwal::where('status', SlotJadwal::STATUS_DIBUKA)
            ->whereDate('tanggal', '>=', $hariIni)
            ->whereDate('tanggal', '<=', WaktuBisnis::hariIni()->addDay()->toDateString())
            ->orderBy('tanggal')
            ->orderBy('jam_mulai')
            ->get()
            // Slot yang jamnya sudah lewat ditolak saat Terima; lebih aman
            // memakai walk-in (tanpa slot) supaya pesanan demo tetap bisa diproses.
            ->filter(fn (SlotJadwal $s) => WaktuBisnis::gabung($s->tanggal, $s->jam_mulai)->isFuture())
            ->values();

        $urutanLayanan = 0;

        foreach ($pelanggan as $orang) {
            foreach ($orang->mobil->sortBy('id_mobil') as $mobil) {
                $dipilih = $slot->first(fn (SlotJadwal $s) => $s->terisi < $s->kapasitas);
                $pakaiLayanan = $layanan->slice($urutanLayanan % $layanan->count(), 2)->values();
                $urutanLayanan++;

                if ($pakaiLayanan->isEmpty()) {
                    $pakaiLayanan = $layanan->take(1);
                }

                $total = $pakaiLayanan->sum(fn (JenisLayanan $l) => (float) $l->harga_jasa);
                $tanggal = $dipilih?->tanggal?->toDateString() ?? $hariIni;

                $pesanan = Pesanan::create([
                    'kode_pesanan' => $this->kodePesanan($tanggal),
                    'id_pelanggan' => $orang->id_pelanggan,
                    'id_mobil' => $mobil->id_mobil,
                    'id_slot' => $dipilih?->id_slot,
                    'keluhan' => 'Servis rutin dan pemeriksaan menyeluruh.',
                    'status' => Pesanan::STATUS_MENUNGGU,
                    'total_biaya' => $total,
                    'waktu_pesan' => now(),
                ]);

                foreach ($pakaiLayanan as $baris) {
                    $pesanan->detailLayanan()->create([
                        'id_layanan' => $baris->id_layanan,
                        'jumlah' => 1,
                        'harga_jasa' => $baris->harga_jasa,
                        'subtotal' => $baris->harga_jasa,
                    ]);
                }

                if ($dipilih !== null) {
                    $dipilih->increment('terisi');
                }

                $pesanan->riwayatStatus()->create([
                    'status' => Pesanan::STATUS_MENUNGGU,
                    'jenis_peristiwa' => 'status_changed',
                    'diubah_oleh' => $admin->id_user,
                    'keterangan' => 'Pesanan dibuat dari aplikasi, menunggu verifikasi bengkel.',
                    'waktu' => now(),
                ]);

                $pesanan->notifikasi()->create([
                    'judul' => 'Pesanan Baru',
                    'pesan' => "Pesanan {$pesanan->kode_pesanan} menunggu verifikasi bengkel.",
                    'waktu_kirim' => now(),
                    'dibaca' => false,
                ]);
            }
        }
    }

    private function kodePesanan(string $tanggal): string
    {
        $prefix = 'PMM-'.date('Ymd', strtotime($tanggal)).'-';
        $urutan = Pesanan::where('kode_pesanan', 'like', $prefix.'%')->count() + 1;

        return $prefix.str_pad((string) $urutan, 3, '0', STR_PAD_LEFT);
    }
}
