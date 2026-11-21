<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MetodeBayar;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Pembayaran dicatat admin saat pelanggan membayar di bengkel; koreksi
 * disimpan di riwayat status sebagai jejak audit.
 */
class PembayaranController extends Controller
{
    /** Catat pembayaran lunas sebesar total biaya untuk pesanan yang sudah selesai. */
    public function store(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_SELESAI) {
            return $this->tolakAksi(
                "Pembayaran hanya dapat dicatat setelah pesanan selesai. Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}."
            );
        }

        $request->merge(['catatan' => ValidasiNama::rapikan($request->input('catatan'))]);
        $wajibTinjau = (bool) $pesanan->selesai_dengan_catatan;
        $data = $request->validate([
            'id_metode' => ['required', 'integer', Rule::exists('tb_metode_bayar', 'id_metode')
                ->where(fn ($query) => $query->where('aktif', true)->where('jenis', '!=', MetodeBayar::JENIS_GARANSI))],
            'catatan' => ['nullable', 'string', 'max:255', 'regex:'.ValidasiNama::POLA],
            'tagihan_ditinjau' => $wajibTinjau ? ['required', 'accepted'] : ['nullable', 'boolean'],
        ], [
            'id_metode.required' => 'Harap pilih metode pembayaran.',
            'id_metode.exists' => 'Metode pembayaran tidak ditemukan atau sudah tidak aktif.',
            'catatan.max' => 'Catatan maksimal :max karakter.',
            'catatan.regex' => 'Catatan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'tagihan_ditinjau.required' => 'Centang "Tagihan sudah ditinjau" sebelum mencatat pembayaran.',
            'tagihan_ditinjau.accepted' => 'Centang "Tagihan sudah ditinjau" sebelum mencatat pembayaran.',
        ]);

        $sudahLunas = DB::transaction(function () use ($request, $pesanan, $data) {
            if ($pesanan->pembayaran()->lockForUpdate()->first()?->sudahLunas()) {
                return true;
            }

            $pesanan->pembayaran()->updateOrCreate([], [
                'id_metode' => $data['id_metode'],
                'jumlah' => $pesanan->total_biaya,
                'status_bayar' => Pembayaran::STATUS_LUNAS,
                'waktu_bayar' => now(),
                'diverifikasi_oleh' => $request->user()->id_user,
                'catatan' => ($data['catatan'] ?? '') ?: null,
            ]);

            $pesanan->notifikasi()->create([
                'judul' => 'Pembayaran Diterima',
                'jenis' => Notifikasi::JENIS_PEMBAYARAN_LUNAS,
                'pesan' => "Pembayaran pesanan {$pesanan->kode_pesanan} sebesar Rp "
                    .number_format((float) $pesanan->total_biaya, 0, ',', '.').' sudah lunas. Terima kasih.',
                'waktu_kirim' => now(),
                'dibaca' => false,
            ]);

            return false;
        });

        if ($sudahLunas) {
            return $this->tolakAksi("Pesanan {$pesanan->kode_pesanan} sudah lunas.");
        }

        return response()->json([
            'status' => 'success',
            'message' => "Pembayaran pesanan {$pesanan->kode_pesanan} dicatat lunas.",
        ]);
    }

    /** Batalkan catatan pembayaran yang salah (misalnya salah pilih metode) dengan alasan wajib. */
    public function destroy(Request $request, Pesanan $pesanan): JsonResponse
    {
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan'))]);
        $data = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'alasan.required' => 'Harap isi alasan pembatalan pembayaran.',
            'alasan.min' => 'Alasan pembatalan minimal :min karakter.',
            'alasan.max' => 'Alasan pembatalan maksimal :max karakter.',
            'alasan.regex' => 'Alasan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ]);

        $dibatalkan = DB::transaction(function () use ($request, $pesanan, $data) {
            $pembayaran = $pesanan->pembayaran()->with('metode')->lockForUpdate()->first();

            if ($pembayaran === null) {
                return false;
            }

            $metode = $pembayaran->metode?->nama_metode ?? 'Metode tidak diketahui';
            $pesanan->riwayatStatus()->create([
                'status' => $pesanan->status,
                'jenis_peristiwa' => RiwayatStatus::PERISTIWA_PEMBAYARAN_DIBATALKAN,
                'keterangan' => 'Catatan pembayaran Rp '.number_format((float) $pembayaran->jumlah, 0, ',', '.')
                    ." ({$metode}) dibatalkan: {$data['alasan']}",
                'metadata' => [
                    'metode' => $metode,
                    'jumlah' => (float) $pembayaran->jumlah,
                    'waktu_bayar' => $pembayaran->waktu_bayar?->copy()->utc()->toIso8601ZuluString(),
                    'dicatat_oleh' => $pembayaran->diverifikasi_oleh,
                    'catatan' => $pembayaran->catatan,
                ],
                'diubah_oleh' => $request->user()->id_user,
                'waktu' => now(),
            ]);

            $pembayaran->delete();

            return true;
        });

        if (! $dibatalkan) {
            return $this->tolakAksi("Pesanan {$pesanan->kode_pesanan} belum memiliki catatan pembayaran.");
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan pembayaran dibatalkan. Catat ulang dengan metode yang benar.',
        ]);
    }

    private function tolakAksi(string $pesan): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $pesan], 422);
    }
}
