<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\JenisLayanan;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Models\SlotJadwal;
use App\Support\WaktuBisnis;
use Illuminate\Support\Facades\DB;

/**
 * Inti proses booking servis; dipisah dari controller agar aturan gate slot, kuota,
 * dan perhitungan biaya ditulis sekali dan bisa dipakai endpoint admin juga.
 */
class BookingService
{
    /**
     * Buat pesanan baru secara atomik: validasi gate slot dengan lockForUpdate(),
     * insert pesanan + rincian, tambah kuota, dan catat riwayat dalam satu transaksi.
     *
     * @param  array{id_mobil:int, id_slot:int, keluhan:string, detail_layanan:array<int, array{id_layanan:int, jumlah:int}>}  $data
     */
    public function buatPesanan(Pelanggan $pelanggan, array $data, ?Pesanan $asal = null, ?int $idAdmin = null): Pesanan
    {
        return DB::transaction(function () use ($pelanggan, $data, $asal, $idAdmin) {
            $pelanggan = Pelanggan::whereKey($pelanggan->id_pelanggan)->lockForUpdate()->firstOrFail();
            if ($asal !== null) {
                $asal = Pesanan::whereKey($asal->id_pesanan)->lockForUpdate()->firstOrFail();
                if ($asal->id_pelanggan !== $pelanggan->id_pelanggan || ! $asal->garansiBerlaku()) {
                    throw new ApiException($this->pesanGaransiTidakBerlaku($asal), 'GARANSI_TIDAK_BERLAKU', 422, [
                        'kode' => 'GARANSI_TIDAK_BERLAKU',
                        'garansi_sampai' => $asal->garansiSampai()?->utc()->toIso8601ZuluString(),
                    ]);
                }
                $data['id_mobil'] = $asal->id_mobil;
            }
            if ($asal === null && ($batas = $pelanggan->diblokirSampai())) {
                $tanggal = WaktuBisnis::tampil($batas)->locale('id')->translatedFormat('j M Y');
                throw new ApiException("Booking diblokir sampai {$tanggal} karena 3 kali tidak datang. Hubungi bengkel.", 'BOOKING_DIBLOKIR', 422, [
                    'kode' => 'BOOKING_DIBLOKIR',
                    'diblokir_sampai' => $batas->utc()->toIso8601ZuluString(),
                ]);
            }

            // Kunci baris slot agar dua permintaan bersamaan tidak sama-sama lolos gate.
            $slot = SlotJadwal::whereKey($data['id_slot'])->lockForUpdate()->first();

            if ($slot === null) {
                throw new ApiException('Slot tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            // Gate slot: status, tanggal, kuota.
            $alasan = $slot->alasanTidakTersedia();

            if ($alasan !== null) {
                throw ApiException::slotTidakTersedia($alasan);
            }

            // Mobil wajib milik pelanggan yang login dan tidak punya pesanan aktif lain.
            $mobil = $this->mobilMilikPelanggan(
                $pelanggan,
                (int) $data['id_mobil'],
                'Mobil tidak ditemukan pada akun Anda.',
            );

            [$rincian, $total] = $this->susunRincianLayanan($data['detail_layanan'] ?? []);
            if ($asal !== null) {
                foreach ($rincian as &$item) {
                    $item['harga_jasa'] = 0;
                    $item['subtotal'] = 0;
                }
                unset($item);
                $total = 0;
            }

            $pesanan = Pesanan::create([
                'kode_pesanan' => $this->generateKodePesanan($slot->tanggal),
                'id_pelanggan' => $pelanggan->id_pelanggan,
                'id_mobil' => $mobil->id_mobil,
                'id_slot' => $slot->id_slot,
                'id_pesanan_asal' => $asal?->id_pesanan,
                'keluhan' => $data['keluhan'],
                'status' => Pesanan::STATUS_MENUNGGU,
                'kanal_pesan' => $idAdmin === null ? Pesanan::KANAL_MOBILE : Pesanan::KANAL_WEB,
                'total_biaya' => $total,
                'waktu_pesan' => now(),
            ]);

            $pesanan->detailLayanan()->createMany($rincian);

            $slot->increment('terisi');

            $this->catatRiwayat(
                $pesanan,
                Pesanan::STATUS_MENUNGGU,
                $idAdmin ?? $pelanggan->user?->id_user,
                $idAdmin === null ? 'Pesanan diajukan melalui aplikasi mobile.' : 'Pesanan garansi dibuat admin melalui panel web.',
            );

            return $pesanan->load(['slot', 'detailLayanan.layanan']);
        });
    }

    /**
     * Buat pesanan dari panel web: slot boleh kosong (walk-in), riwayat atas nama admin,
     * dan status awal tetap `menunggu` agar melewati alur terima/tolak yang sama.
     *
     * @param  array{id_mobil:int, id_slot:?int, keluhan:string, detail_layanan:array<int, array{id_layanan:int, jumlah:int}>}  $data
     */
    public function buatPesananAdmin(Pelanggan $pelanggan, array $data, int $idAdmin): Pesanan
    {
        return DB::transaction(function () use ($pelanggan, $data, $idAdmin) {
            $slot = $data['id_slot'] !== null ? $this->kunciSlotTersedia((int) $data['id_slot']) : null;
            $mobil = $this->mobilMilikPelanggan($pelanggan, (int) $data['id_mobil']);

            [$rincian, $total] = $this->susunRincianLayanan($data['detail_layanan'] ?? []);

            $pesanan = Pesanan::create([
                'kode_pesanan' => $this->generateKodePesanan($slot?->tanggal ?? WaktuBisnis::hariIni()),
                'id_pelanggan' => $pelanggan->id_pelanggan,
                'id_mobil' => $mobil->id_mobil,
                'id_slot' => $slot?->id_slot,
                'keluhan' => $data['keluhan'],
                'status' => Pesanan::STATUS_MENUNGGU,
                'kanal_pesan' => Pesanan::KANAL_WEB,
                'total_biaya' => $total,
                'waktu_pesan' => now(),
            ]);

            $pesanan->detailLayanan()->createMany($rincian);
            $slot?->increment('terisi');

            $this->catatRiwayat(
                $pesanan,
                Pesanan::STATUS_MENUNGGU,
                $idAdmin,
                $slot === null
                    ? 'Pesanan walk-in dibuat admin melalui panel web.'
                    : 'Pesanan dibuat admin melalui panel web.',
            );

            $pesanan->notifikasi()->create([
                'judul' => 'Pesanan Dibuat oleh Bengkel',
                'pesan' => "Bengkel membuat pesanan {$pesanan->kode_pesanan} atas nama Anda untuk mobil {$mobil->plat_nomor}.",
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return $pesanan;
        });
    }

    /**
     * Ubah rincian pesanan yang belum dikerjakan; pindah slot dikunci berurutan agar tidak deadlock,
     * dan snapshot tarif layanan lama dipertahankan.
     *
     * @param  array{id_mobil:int, id_slot:?int, keluhan:string, detail_layanan:array<int, array{id_layanan:int, jumlah:int}>}  $data
     */
    public function ubahPesanan(Pesanan $pesanan, array $data, int $idAdmin): Pesanan
    {
        return DB::transaction(function () use ($pesanan, $data, $idAdmin) {
            $pesanan = Pesanan::whereKey($pesanan->getKey())->lockForUpdate()->firstOrFail();

            if (! $pesanan->dapatDiubah()) {
                throw new ApiException(
                    "Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status} dan tidak dapat diubah lagi.",
                    'PESANAN_TIDAK_DAPAT_DIUBAH',
                    422,
                    ['kode' => 'PESANAN_TIDAK_DAPAT_DIUBAH'],
                );
            }

            if ($pesanan->bukan_garansi && $pesanan->detailLayanan()->menunggu()->exists()) {
                throw new ApiException(
                    'Rincian tidak dapat diubah selama jasa Bukan Garansi masih menunggu persetujuan pelanggan.',
                    'PESANAN_TIDAK_DAPAT_DIUBAH',
                    422,
                    ['kode' => 'PESANAN_TIDAK_DAPAT_DIUBAH'],
                );
            }

            $mobil = $this->mobilMilikPelanggan(
                $pesanan->pelanggan,
                (int) $data['id_mobil'],
                kecualiIdPesanan: $pesanan->id_pesanan,
            );

            $slotLama = $pesanan->id_slot !== null ? (int) $pesanan->id_slot : null;
            $slotBaru = $data['id_slot'] !== null ? (int) $data['id_slot'] : null;

            if ($slotLama !== $slotBaru) {
                $this->pindahSlot($slotLama, $slotBaru);
            }

            $hargaLama = $pesanan->detailLayanan()->pluck('harga_jasa', 'id_layanan')->all();
            [$rincian] = $this->susunRincianLayanan($data['detail_layanan'] ?? [], $hargaLama);
            if ($pesanan->id_pesanan_asal !== null && ! $pesanan->bukan_garansi) {
                foreach ($rincian as &$item) {
                    $item['harga_jasa'] = 0;
                    $item['subtotal'] = 0;
                }
                unset($item);
            }

            $pesanan->detailLayanan()->delete();
            $pesanan->detailLayanan()->createMany($rincian);

            $pesanan->update([
                'id_mobil' => $mobil->id_mobil,
                'id_slot' => $slotBaru,
                'keluhan' => $data['keluhan'],
                'total_biaya' => (float) $pesanan->detailLayanan()->sum('subtotal')
                    + (float) $pesanan->detailSparepart()->disetujui()->sum('subtotal'),
            ]);

            $pesanan->riwayatStatus()->create([
                'status' => $pesanan->status,
                'jenis_peristiwa' => RiwayatStatus::PERISTIWA_PESANAN_DIUBAH,
                'keterangan' => 'Rincian pesanan diperbarui admin.',
                'metadata' => [
                    'id_slot_lama' => $slotLama,
                    'id_slot_baru' => $slotBaru,
                    'sumber' => 'admin',
                ],
                'diubah_oleh' => $idAdmin,
                'waktu' => now(),
            ]);

            $pesanan->notifikasi()->create([
                'judul' => 'Pesanan Diperbarui',
                'pesan' => "Rincian pesanan {$pesanan->kode_pesanan} telah diperbarui oleh bengkel. Silakan cek detailnya.",
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return $pesanan;
        });
    }

    /**
     * Hapus permanen pesanan web yang belum diproses dan kembalikan kuotanya.
     * Rincian, riwayat, dan notifikasi ikut terhapus lewat FK cascade.
     */
    public function hapusPesanan(Pesanan $pesanan): string
    {
        return DB::transaction(function () use ($pesanan) {
            $pesanan = Pesanan::whereKey($pesanan->getKey())->lockForUpdate()->firstOrFail();

            if (! $pesanan->dapatDihapus()) {
                throw new ApiException(
                    "Pesanan {$pesanan->kode_pesanan} tidak dapat dihapus. Hanya pesanan buatan admin yang masih menunggu yang boleh dihapus; gunakan Tolak untuk pesanan lain.",
                    'PESANAN_TIDAK_DAPAT_DIHAPUS',
                    422,
                    ['kode' => 'PESANAN_TIDAK_DAPAT_DIHAPUS'],
                );
            }

            if ($pesanan->id_slot !== null) {
                $this->pindahSlot((int) $pesanan->id_slot, null);
            }

            $kode = $pesanan->kode_pesanan;
            $pesanan->delete();

            return $kode;
        });
    }

    /**
     * Kode PMM-YYYYMMDD-NNN urut per hari; index unik jadi pengaman terakhir bila dua transaksi bersamaan.
     */
    public function generateKodePesanan(\DateTimeInterface $tanggal): string
    {
        $prefix = 'PMM-'.$tanggal->format('Ymd').'-';

        $terakhir = Pesanan::where('kode_pesanan', 'like', $prefix.'%')
            ->orderByDesc('kode_pesanan')
            ->value('kode_pesanan');

        $urutan = $terakhir === null ? 1 : ((int) substr($terakhir, -3)) + 1;

        return $prefix.str_pad((string) $urutan, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Susun rincian layanan beserta snapshot tarif dan totalnya.
     *
     * @param  array<int, array{id_layanan:int, jumlah:int}>  $detailLayanan
     * @param  array<int, string>  $hargaLama  snapshot tarif yang dipertahankan, per id_layanan
     * @return array{0: array<int, array{id_layanan:int, jumlah:int, harga_jasa:mixed, subtotal:float}>, 1: float}
     */
    private function susunRincianLayanan(array $detailLayanan, array $hargaLama = []): array
    {
        $idLayanan = collect($detailLayanan)->pluck('id_layanan')->all();
        $master = JenisLayanan::whereIn('id_layanan', $idLayanan)->get()->keyBy('id_layanan');

        $rincian = [];
        $total = 0.0;

        foreach ($detailLayanan as $item) {
            $layanan = $master->get($item['id_layanan']);

            // Terjaga oleh validasi exists, ini hanya jaring pengaman.
            if ($layanan === null) {
                throw new ApiException('Layanan tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            $harga = $hargaLama[$layanan->id_layanan] ?? $layanan->harga_jasa;
            $subtotal = (float) $harga * (int) $item['jumlah'];
            $total += $subtotal;

            $rincian[] = [
                'id_layanan' => $layanan->id_layanan,
                'jumlah' => (int) $item['jumlah'],
                'harga_jasa' => $harga,
                'subtotal' => $subtotal,
            ];
        }

        return [$rincian, $total];
    }

    private function kunciSlotTersedia(int $idSlot): SlotJadwal
    {
        $slot = SlotJadwal::whereKey($idSlot)->lockForUpdate()->first();

        if ($slot === null) {
            throw new ApiException('Slot tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
        }

        $alasan = $slot->alasanTidakTersedia();

        if ($alasan !== null) {
            throw ApiException::slotTidakTersedia($alasan);
        }

        return $slot;
    }

    /**
     * Ambil mobil milik pelanggan dan pastikan tidak punya pesanan aktif lain;
     * baris dikunci agar dua booking bersamaan tidak sama-sama lolos.
     */
    private function mobilMilikPelanggan(
        Pelanggan $pelanggan,
        int $idMobil,
        string $pesanTidakDitemukan = 'Mobil tidak terdaftar atas nama pelanggan ini.',
        ?int $kecualiIdPesanan = null,
    ): Mobil {
        $mobil = Mobil::where('id_mobil', $idMobil)
            ->where('id_pelanggan', $pelanggan->id_pelanggan)
            ->lockForUpdate()
            ->first();

        if ($mobil === null) {
            throw ApiException::mobilTidakTersedia($pesanTidakDitemukan);
        }

        $pesananAktif = Pesanan::where('id_mobil', $mobil->id_mobil)
            ->whereIn('status', Pesanan::STATUS_AKTIF)
            ->when($kecualiIdPesanan, fn ($q, $id) => $q->whereKeyNot($id))
            ->value('kode_pesanan');

        if ($pesananAktif !== null) {
            throw new ApiException(
                "Mobil {$mobil->plat_nomor} masih memiliki pesanan aktif ({$pesananAktif}). "
                    .'Selesaikan atau batalkan pesanan tersebut terlebih dahulu.',
                'MOBIL_SEDANG_DIPESAN',
                422,
                ['kode' => 'MOBIL_SEDANG_DIPESAN', 'kode_pesanan' => $pesananAktif],
            );
        }

        return $mobil;
    }

    /**
     * Kembalikan kuota slot lama dan pakai slot baru; slot baru wajib lolos gate,
     * slot lama cukup dikunci karena boleh sudah lewat atau ditutup.
     */
    private function pindahSlot(?int $idSlotLama, ?int $idSlotBaru): void
    {
        $urutanKunci = array_values(array_filter([$idSlotLama, $idSlotBaru]));
        sort($urutanKunci);

        $terkunci = SlotJadwal::whereKey($urutanKunci)
            ->orderBy('id_slot')
            ->lockForUpdate()
            ->get()
            ->keyBy('id_slot');

        if ($idSlotBaru !== null) {
            $slotBaru = $terkunci->get($idSlotBaru);

            if ($slotBaru === null) {
                throw new ApiException('Slot tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            $alasan = $slotBaru->alasanTidakTersedia();

            if ($alasan !== null) {
                throw ApiException::slotTidakTersedia($alasan);
            }

            $slotBaru->increment('terisi');
        }

        $slotLama = $idSlotLama !== null ? $terkunci->get($idSlotLama) : null;

        if ($slotLama !== null && $slotLama->terisi > 0) {
            $slotLama->decrement('terisi');
        }
    }

    /** Pesan penolakan garansi; urutannya penting agar penyebab pertama yang tampil. */
    private function pesanGaransiTidakBerlaku(Pesanan $asal): string
    {
        if ($asal->status !== Pesanan::STATUS_SELESAI) {
            return 'Garansi hanya untuk pesanan yang sudah selesai.';
        }

        if ($asal->id_pesanan_asal !== null) {
            return 'Pesanan garansi tidak dapat digaransi lagi.';
        }

        if ($asal->selesai_dengan_catatan) {
            return 'Pesanan selesai dengan catatan tidak mendapat garansi.';
        }

        $garansi = Pesanan::where('id_pesanan_asal', $asal->id_pesanan)
            ->whereIn('status', Pesanan::STATUS_GARANSI_MENGUNCI)
            ->first();

        if ($garansi !== null) {
            return "Garansi untuk pesanan ini sudah diajukan ({$garansi->kode_pesanan}).";
        }

        $batas = $asal->garansiSampai();

        if ($batas === null) {
            return 'Garansi berlaku setelah pesanan lunas.';
        }

        return 'Garansi berakhir '.WaktuBisnis::tampil($batas)->locale('id')->translatedFormat('j M Y').'.';
    }

    /** Catat satu baris riwayat status. */
    public function catatRiwayat(
        Pesanan $pesanan,
        string $status,
        ?int $idUser = null,
        ?string $keterangan = null,
    ): RiwayatStatus {
        return $pesanan->riwayatStatus()->create([
            'status' => $status,
            'keterangan' => $keterangan,
            'diubah_oleh' => $idUser,
            'waktu' => now(),
        ]);
    }
}
