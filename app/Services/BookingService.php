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
 * Intelisensi inti proses booking servis.
 *
 * Dipisahkan dari controller agar aturan gate slot, kuota, dan perhitungan
 * biaya hanya ditulis SEKALI dan dapat dipakai ulang oleh endpoint admin
 * (walk-in / pesanan manual) pada fase website.
 */
class BookingService
{
    /**
     * Buat pesanan baru secara atomik.
     *
     * Seluruh langkah dibungkus satu transaksi: validasi gate slot dengan
     * lockForUpdate(), insert pesanan + rincian layanan, penambahan kuota
     * slot, dan pencatatan riwayat status pertama.
     *
     * @param  array{id_mobil:int, id_slot:int, keluhan:string, detail_layanan:array<int, array{id_layanan:int, jumlah:int}>}  $data
     */
    public function buatPesanan(Pelanggan $pelanggan, array $data): Pesanan
    {
        return DB::transaction(function () use ($pelanggan, $data) {
            // 1. Kunci baris slot agar dua permintaan bersamaan tidak bisa
            //    membaca `terisi` yang sama lalu sama-sama lolos gate.
            $slot = SlotJadwal::whereKey($data['id_slot'])->lockForUpdate()->first();

            if ($slot === null) {
                throw new ApiException('Slot tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
            }

            // 2. Gate slot: status, tanggal, kuota.
            $alasan = $slot->alasanTidakTersedia();

            if ($alasan !== null) {
                throw ApiException::slotTidakTersedia($alasan);
            }

            // 3. Mobil wajib milik pelanggan yang login dan tidak sedang
            //    punya pesanan aktif lain.
            $mobil = $this->mobilMilikPelanggan(
                $pelanggan,
                (int) $data['id_mobil'],
                'Mobil tidak ditemukan pada akun Anda.',
            );

            // 4. Susun rincian beserta snapshot tarifnya.
            [$rincian, $total] = $this->susunRincianLayanan($data['detail_layanan'] ?? []);

            // 5. Insert pesanan.
            $pesanan = Pesanan::create([
                'kode_pesanan' => $this->generateKodePesanan($slot->tanggal),
                'id_pelanggan' => $pelanggan->id_pelanggan,
                'id_mobil' => $mobil->id_mobil,
                'id_slot' => $slot->id_slot,
                'keluhan' => $data['keluhan'],
                'status' => Pesanan::STATUS_MENUNGGU,
                'kanal_pesan' => Pesanan::KANAL_MOBILE,
                'total_biaya' => $total,
                'waktu_pesan' => now(),
            ]);

            // 6. Insert rincian layanan + hitung total.
            $pesanan->detailLayanan()->createMany($rincian);

            // 7. Tambah pemakaian kuota slot.
            $slot->increment('terisi');

            // 8. Riwayat status pertama.
            $this->catatRiwayat(
                $pesanan,
                Pesanan::STATUS_MENUNGGU,
                $pelanggan->user?->id_user,
                'Pesanan diajukan melalui aplikasi mobile.',
            );

            return $pesanan->load(['slot', 'detailLayanan.layanan']);
        });
    }

    /**
     * Buat pesanan dari panel web atas nama pelanggan terdaftar.
     *
     * Berbeda dari booking mobile: slot boleh kosong (walk-in, kuota tidak
     * tersentuh) dan riwayat pertama dicatat atas nama admin. Status awal
     * tetap `menunggu` agar pesanan melewati alur terima/tolak yang sama.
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
     * Ubah rincian pesanan yang belum dikerjakan.
     *
     * Pindah slot mengunci slot lama dan baru dengan urutan id tetap agar dua
     * perubahan bersamaan tidak saling menunggu (deadlock). Layanan yang tetap
     * dipilih mempertahankan snapshot tarif lamanya, sehingga perubahan harga
     * master tidak ikut mengubah pesanan yang sudah berjalan.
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
     * Kode pesanan berformat PMM-YYYYMMDD-NNN, urut per hari.
     *
     * Nomor urut dicari dari pesanan dengan prefix tanggal yang sama.
     * Index unik pada kode_pesanan menjadi pengaman terakhir: bila dua
     * transaksi benar-benar bersamaan, UniqueConstraintViolationException
     * akan menggagalkan salah satunya — pemanggil boleh mencoba lagi.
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
     * Ambil mobil milik pelanggan dan pastikan tidak sedang punya pesanan
     * aktif lain. Satu mobil fisik tidak bisa diservis di dua jadwal.
     *
     * Baris mobil dikunci agar dua booking bersamaan untuk mobil yang sama
     * tidak sama-sama lolos pemeriksaan.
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
     * Kembalikan kuota slot lama dan pakai kuota slot baru.
     *
     * Slot baru wajib lolos gate; slot lama cukup dikunci karena boleh saja
     * sudah lewat atau ditutup.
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

    /**
     * Catat satu baris riwayat status.
     */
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
