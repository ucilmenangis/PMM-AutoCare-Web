<?php

namespace Database\Seeders;

use App\Models\GerakanStok;
use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\Sparepart;
use App\Models\User;
use App\Support\WaktuBisnis;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Pesanan demo: enam pesanan menunggu (untuk alur verifikasi) dan enam selesai
 * (agar kartu, grafik, laporan, dan margin sparepart dashboard terisi).
 */
class PesananSeeder extends Seeder
{
    private const EMAIL_PELANGGAN = [
        'budi@example.com',
        'siti@example.com',
        'rian@example.com',
        'agus@example.com',
    ];

    /** Enam mobil pertama untuk pesanan menunggu, sisanya pesanan selesai. */
    private const JUMLAH_MENUNGGU = 6;

    /** Selisih hari pesanan selesai terhadap hari seed, berurutan per pesanan. */
    private const OFFSET_SELESAI = [0, 1, 2, 3, 5, 6];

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

        $urutan = 0;
        $urutanSelesai = 0;
        $sparepartTersedia = Sparepart::where('stok', '>', 0)->orderBy('id_sparepart')->get();

        foreach ($pelanggan as $orang) {
            foreach ($orang->mobil->sortBy('id_mobil') as $mobil) {
                $urutan++;

                if ($urutan <= self::JUMLAH_MENUNGGU) {
                    $this->buatMenunggu($orang, $mobil, $layanan, $urutan, $slot, $hariIni, $admin);
                } else {
                    // Tiap pesanan selesai memakai sparepart berbeda supaya
                    // daftar margin dashboard tidak hanya berisi satu barang.
                    $offsetHari = self::OFFSET_SELESAI[$urutanSelesai] ?? 6;
                    $urutanSelesai++;
                    $this->buatSelesai($orang, $mobil, $layanan, $urutan, $offsetHari, $sparepartTersedia, $admin);
                }
            }
        }
    }

    private function buatMenunggu(
        Pelanggan $orang,
        Mobil $mobil,
        Collection $layanan,
        int $urutan,
        Collection $slot,
        string $hariIni,
        User $admin,
    ): void {
        $dipilih = $slot->first(fn (SlotJadwal $s) => $s->terisi < $s->kapasitas);
        $pakaiLayanan = $this->pilihLayanan($layanan, $urutan);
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

    private function buatSelesai(
        Pelanggan $orang,
        Mobil $mobil,
        Collection $layanan,
        int $urutan,
        int $offsetHari,
        Collection $sparepartTersedia,
        User $admin,
    ): void {
        $selesai = $offsetHari === 0
            ? WaktuBisnis::sekarang()
            : WaktuBisnis::hariIni()->subDays($offsetHari)->setTime(11, 30)->utc();

        $waktuPesan = $selesai->copy()->subHours(4);
        $pakaiLayanan = $this->pilihLayanan($layanan, $urutan);
        $total = $pakaiLayanan->sum(fn (JenisLayanan $l) => (float) $l->harga_jasa);

        // Bergilir agar margin tiap sparepart tampil di dashboard (top 5).
        $sparepart = $sparepartTersedia->isEmpty()
            ? null
            : $sparepartTersedia[$urutan % $sparepartTersedia->count()];
        $jumlahSparepart = $sparepart === null ? 0 : ($urutan % 2) + 1;
        $subtotalSparepart = $sparepart === null ? 0.0 : (float) $sparepart->harga * $jumlahSparepart;
        $total += $subtotalSparepart;

        $pesanan = Pesanan::create([
            'kode_pesanan' => $this->kodePesanan($waktuPesan->toDateString()),
            'id_pelanggan' => $orang->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => null,
            'keluhan' => 'Servis berkala, kendaraan sudah diambil pelanggan.',
            'status' => Pesanan::STATUS_SELESAI,
            'total_biaya' => $total,
            'waktu_pesan' => $waktuPesan,
            'datang_at' => $selesai->copy()->subHours(3),
            'siap_dicek_at' => $selesai->copy()->subHour(),
        ]);

        foreach ($pakaiLayanan as $baris) {
            $pesanan->detailLayanan()->create([
                'id_layanan' => $baris->id_layanan,
                'jumlah' => 1,
                'harga_jasa' => $baris->harga_jasa,
                'subtotal' => $baris->harga_jasa,
            ]);
        }

        if ($sparepart !== null) {
            $detail = $pesanan->detailSparepart()->create([
                'id_sparepart' => $sparepart->id_sparepart,
                'jumlah' => $jumlahSparepart,
                'harga' => $sparepart->harga,
                'subtotal' => $subtotalSparepart,
            ]);

            $stokSebelum = (int) $sparepart->stok;
            $sparepart->decrement('stok', $jumlahSparepart);

            GerakanStok::create([
                'id_sparepart' => $sparepart->id_sparepart,
                'jenis' => GerakanStok::JENIS_KELUAR,
                'jumlah' => $jumlahSparepart,
                'stok_sebelum' => $stokSebelum,
                'stok_sesudah' => $stokSebelum - $jumlahSparepart,
                'sumber' => GerakanStok::SUMBER_PESANAN,
                'id_sumber' => $detail->id_detail,
                'keterangan' => "Pemakaian pada pesanan {$pesanan->kode_pesanan}",
                'dicatat_oleh' => $admin->id_user,
                'waktu' => $selesai,
            ]);
        }

        $mekanik = Mekanik::where('aktif', true)->orderBy('id_mekanik')->get();
        $pilihan = $mekanik[$urutan % max(1, $mekanik->count())] ?? $mekanik->first();

        if ($pilihan !== null) {
            Pengerjaan::create([
                'id_pesanan' => $pesanan->id_pesanan,
                'id_mekanik' => $pilihan->id_mekanik,
                'peran' => Pengerjaan::PERAN_PENANGGUNG_JAWAB,
                'dicatat_oleh' => $admin->id_user,
                'waktu_mulai' => $selesai->copy()->subMinutes(90),
                'waktu_selesai' => $selesai,
            ]);
        }

        foreach ([
            [Pesanan::STATUS_MENUNGGU, $waktuPesan, 'Pesanan dibuat dari aplikasi, menunggu verifikasi bengkel.'],
            [Pesanan::STATUS_DITERIMA, $waktuPesan->copy()->addMinutes(30), 'Pesanan disetujui admin dan dijadwalkan.'],
            [Pesanan::STATUS_DIKERJAKAN, $selesai->copy()->subHours(2), 'Kendaraan sedang dikerjakan mekanik.'],
            [Pesanan::STATUS_SIAP_DICEK, $selesai->copy()->subHour(), 'Pengerjaan selesai, menunggu pemeriksaan.'],
            [Pesanan::STATUS_SELESAI, $selesai, 'Pengerjaan selesai, kendaraan siap diambil.'],
        ] as [$status, $waktu, $keterangan]) {
            $pesanan->riwayatStatus()->create([
                'status' => $status,
                'jenis_peristiwa' => 'status_changed',
                'diubah_oleh' => $admin->id_user,
                'keterangan' => $keterangan,
                'waktu' => $waktu,
            ]);
        }
    }

    /** Dua layanan bergilir agar tiap pesanan tidak selalu sama. */
    private function pilihLayanan(Collection $layanan, int $urutan): Collection
    {
        $pakai = $layanan->slice($urutan % $layanan->count(), 2)->values();

        return $pakai->isEmpty() ? $layanan->take(1) : $pakai;
    }

    private function kodePesanan(string $tanggal): string
    {
        $prefix = 'PMM-'.date('Ymd', strtotime($tanggal)).'-';
        $urutan = Pesanan::where('kode_pesanan', 'like', $prefix.'%')->count() + 1;

        return $prefix.str_pad((string) $urutan, 3, '0', STR_PAD_LEFT);
    }
}
