<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Services\PesananService;
use App\Support\WaktuBisnis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Kedatangan pelanggan untuk pesanan yang sudah diterima: tidak datang
 * (pesanan dibatalkan) atau datang terlambat (dilayani sebagai walk-in).
 */
class PesananKedatanganController extends Controller
{
    public function __construct(private PesananService $pesananService) {}

    public function maafkan(Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->tidak_datang_at === null || $pesanan->dimaafkan_at !== null) {
            return $this->tolakAksi('Pesanan tidak dapat dimaafkan.');
        }

        $pesanan->forceFill(['dimaafkan_at' => now()])->save();

        return response()->json(['status' => 'success', 'message' => 'Ketidakhadiran dimaafkan.']);
    }

    public function datang(Request $request, Pesanan $pesanan): JsonResponse
    {
        if (! $this->pesananService->tandaiDatang($pesanan, $request->user()->id_user)) {
            return $this->tolakAksi('Kedatangan sudah dicatat atau status berubah.');
        }

        return response()->json(['status' => 'success', 'message' => 'Kedatangan mobil dicatat.']);
    }

    public function tidakDatang(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($tolak = $this->alasanBelumBoleh($pesanan)) {
            return $tolak;
        }

        if (! $this->pesananService->tandaiTidakDatang($pesanan, $request->user()->id_user)) {
            return $this->tolakAksi('Status pesanan sudah berubah. Muat ulang halaman.');
        }

        return response()->json([
            'status' => 'success',
            'message' => "Pesanan {$pesanan->kode_pesanan} dibatalkan karena pelanggan tidak datang. Kuota slot dikembalikan.",
        ]);
    }

    public function walkIn(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($pesanan->id_slot === null) {
            return $this->tolakAksi("Pesanan {$pesanan->kode_pesanan} sudah tanpa slot (walk-in).");
        }

        if ($tolak = $this->alasanBelumBoleh($pesanan)) {
            return $tolak;
        }

        if (! $this->pesananService->jadikanWalkIn($pesanan, $request->user()->id_user)) {
            return $this->tolakAksi('Status pesanan sudah berubah. Muat ulang halaman.');
        }

        return response()->json([
            'status' => 'success',
            'message' => "Pesanan {$pesanan->kode_pesanan} dilayani sebagai walk-in. Slot jadwalnya dilepas.",
        ]);
    }

    /** Hanya pesanan diterima, dan bila memakai slot, setelah toleransi keterlambatan habis. */
    private function alasanBelumBoleh(Pesanan $pesanan): ?JsonResponse
    {
        if ($pesanan->status !== Pesanan::STATUS_DITERIMA) {
            return $this->tolakAksi(
                "Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}. Kedatangan hanya ditandai untuk pesanan yang sudah diterima."
            );
        }

        if ($pesanan->bolehTandaiKedatangan()) {
            return null;
        }

        $batas = WaktuBisnis::tampil($pesanan->batasTerlambat())->format('H:i');

        return $this->tolakAksi(
            "Pelanggan belum terlambat. Toleransi keterlambatan berlaku sampai pukul {$batas} WIB."
        );
    }

    private function tolakAksi(string $pesan): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $pesan], 422);
    }
}
