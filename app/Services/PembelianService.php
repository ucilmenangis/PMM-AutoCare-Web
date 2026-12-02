<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\GerakanStok;
use App\Models\Pembelian;
use App\Models\Sparepart;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan pembelian sparepart: stok bertambah, harga beli rata-rata dihitung,
 * dan setiap perubahan stok masuk ke kartu stok.
 */
class PembelianService
{
    /**
     * Simpan satu nota pembelian. Semua baris dibungkus satu transaksi; bila satu
     * gagal, stok tidak berubah sama sekali.
     *
     * @param  array<string, mixed>  $data
     */
    public function catat(array $data, int $idAdmin): Pembelian
    {
        return DB::transaction(function () use ($data, $idAdmin) {
            $items = collect($data['items'])
                ->sortBy('id_sparepart')
                ->values();

            $spareparts = Sparepart::query()
                ->whereIn('id_sparepart', $items->pluck('id_sparepart')->unique())
                ->orderBy('id_sparepart')
                ->lockForUpdate()
                ->get()
                ->keyBy('id_sparepart');

            $total = 0.0;
            $baris = [];

            foreach ($items as $item) {
                $sparepart = $spareparts[(int) $item['id_sparepart']] ?? null;

                if ($sparepart === null) {
                    throw new ApiException(
                        'Sparepart pada nota tidak ditemukan.',
                        'NOT_FOUND',
                        404,
                        ['kode' => 'NOT_FOUND'],
                    );
                }

                $jumlah = (int) $item['jumlah'];
                $hargaBeli = (float) $item['harga_beli'];
                $stokSebelum = (int) $sparepart->stok;
                $stokSesudah = $stokSebelum + $jumlah;
                $subtotal = round($jumlah * $hargaBeli, 2);
                $total += $subtotal;

                $nilaiLama = $stokSebelum * (float) $sparepart->harga_beli;
                $hargaRata = $stokSesudah === 0
                    ? $hargaBeli
                    : round(($nilaiLama + $jumlah * $hargaBeli) / $stokSesudah, 2);

                $baris[] = [
                    'sparepart' => $sparepart,
                    'jumlah' => $jumlah,
                    'harga_beli' => $hargaBeli,
                    'subtotal' => $subtotal,
                    'stok_sebelum' => $stokSebelum,
                    'stok_sesudah' => $stokSesudah,
                    'harga_rata' => $hargaRata,
                ];
            }

            $pembelian = Pembelian::create([
                'kode_pembelian' => $this->kodeBaru((string) $data['tanggal']),
                'id_pemasok' => (int) $data['id_pemasok'],
                'tanggal' => $data['tanggal'],
                'status_bayar' => $data['status_bayar'],
                'jatuh_tempo' => $data['status_bayar'] === Pembelian::STATUS_UTANG ? $data['jatuh_tempo'] : null,
                'total' => round($total, 2),
                'dicatat_oleh' => $idAdmin,
                'catatan' => $data['catatan'] ?? null,
            ]);

            foreach ($baris as $item) {
                $sparepart = $item['sparepart'];

                $pembelian->detail()->create([
                    'id_sparepart' => $sparepart->id_sparepart,
                    'jumlah' => $item['jumlah'],
                    'harga_beli' => $item['harga_beli'],
                    'subtotal' => $item['subtotal'],
                    'stok_sebelum' => $item['stok_sebelum'],
                    'stok_sesudah' => $item['stok_sesudah'],
                ]);

                $sparepart->update([
                    'stok' => $item['stok_sesudah'],
                    'harga_beli' => $item['harga_rata'],
                ]);

                GerakanStok::create([
                    'id_sparepart' => $sparepart->id_sparepart,
                    'jenis' => GerakanStok::JENIS_MASUK,
                    'jumlah' => $item['jumlah'],
                    'stok_sebelum' => $item['stok_sebelum'],
                    'stok_sesudah' => $item['stok_sesudah'],
                    'sumber' => GerakanStok::SUMBER_PEMBELIAN,
                    'id_sumber' => $pembelian->id_pembelian,
                    'keterangan' => "Pembelian {$pembelian->kode_pembelian}",
                    'dicatat_oleh' => $idAdmin,
                    'waktu' => now(),
                ]);
            }

            return $pembelian->load('detail.sparepart', 'pemasok');
        });
    }

    /**
     * Batalkan nota: stok dikurangi kembali. Ditolak bila stok sekarang sudah
     * lebih kecil dari jumlah yang pernah masuk.
     */
    public function batalkan(Pembelian $pembelian, string $alasan, int $idAdmin): void
    {
        DB::transaction(function () use ($pembelian, $alasan, $idAdmin) {
            $segar = Pembelian::whereKey($pembelian->id_pembelian)->lockForUpdate()->firstOrFail();

            if ($segar->sudahDibatalkan()) {
                throw new ApiException('Pembelian ini sudah dibatalkan.', 'SUDAH_DIBATALKAN', 422);
            }

            $details = $segar->detail()->orderBy('id_sparepart')->get();

            foreach ($details as $detail) {
                $sparepart = Sparepart::whereKey($detail->id_sparepart)->lockForUpdate()->first();

                if ($sparepart === null || (int) $sparepart->stok < (int) $detail->jumlah) {
                    throw new ApiException(
                        'Stok sudah terpakai, pembelian tidak bisa dibatalkan.',
                        'STOK_TERPAKAI',
                        422,
                    );
                }
            }

            foreach ($details as $detail) {
                $sparepart = Sparepart::whereKey($detail->id_sparepart)->firstOrFail();
                $sebelum = (int) $sparepart->stok;
                $sesudah = $sebelum - (int) $detail->jumlah;

                $sparepart->update(['stok' => $sesudah]);

                GerakanStok::create([
                    'id_sparepart' => $sparepart->id_sparepart,
                    'jenis' => GerakanStok::JENIS_KOREKSI,
                    'jumlah' => (int) $detail->jumlah,
                    'stok_sebelum' => $sebelum,
                    'stok_sesudah' => $sesudah,
                    'sumber' => GerakanStok::SUMBER_KOREKSI,
                    'id_sumber' => $segar->id_pembelian,
                    'keterangan' => "Batal pembelian {$segar->kode_pembelian}: {$alasan}",
                    'dicatat_oleh' => $idAdmin,
                    'waktu' => now(),
                ]);
            }

            $segar->update([
                'dibatalkan_at' => now(),
                'alasan_batal' => $alasan,
            ]);
        });
    }

    /** Tandai utang sudah dibayar; permintaan kedua tidak mengubah waktu bayar. */
    public function tandaiLunas(Pembelian $pembelian): void
    {
        DB::transaction(function () use ($pembelian) {
            $segar = Pembelian::whereKey($pembelian->id_pembelian)->lockForUpdate()->firstOrFail();

            if ($segar->status_bayar !== Pembelian::STATUS_UTANG) {
                throw new ApiException('Pembelian tunai tidak perlu ditandai lunas.', 'BUKAN_UTANG', 422);
            }

            if ($segar->sudahDibatalkan()) {
                throw new ApiException('Pembelian yang dibatalkan tidak bisa dilunasi.', 'SUDAH_DIBATALKAN', 422);
            }

            if ($segar->dibayar_at === null) {
                $segar->update(['dibayar_at' => now()]);
            }
        });
    }

    /** Kode nota per tanggal: PBL-YYYYMMDD-NNN. */
    private function kodeBaru(string $tanggal): string
    {
        $prefix = 'PBL-'.str_replace('-', '', $tanggal).'-';
        $urutan = Pembelian::where('kode_pembelian', 'like', $prefix.'%')->count() + 1;

        return $prefix.str_pad((string) $urutan, 3, '0', STR_PAD_LEFT);
    }
}
