<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Services\PenugasanMekanikService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Ubah tim mekanik selama pesanan diterima atau dikerjakan: tambah atau lepas pembantu.
 * Dipakai misalnya saat pekerjaan ternyata berat, atau mekanik pembantu dibutuhkan di mobil lain.
 */
class PenugasanMekanikController extends Controller
{
    public function __construct(private PenugasanMekanikService $penugasan) {}

    public function store(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($tolak = $this->timTerkunci($pesanan)) {
            return $tolak;
        }

        $data = $request->validate([
            'id_mekanik' => ['required', 'integer', Rule::exists('tb_mekanik', 'id_mekanik')->where('aktif', true)],
        ], [
            'id_mekanik.required' => 'Harap pilih mekanik pembantu.',
            'id_mekanik.exists' => 'Mekanik yang dipilih tidak ditemukan atau sudah tidak aktif.',
        ]);

        $tugas = DB::transaction(
            fn () => $this->penugasan->tambahPembantu($pesanan, (int) $data['id_mekanik'], $request->user()->id_user)
        );

        return response()->json([
            'status' => 'success',
            'message' => "{$tugas->mekanik->nama} ditambahkan sebagai mekanik pembantu.",
        ]);
    }

    public function destroy(Pesanan $pesanan, Pengerjaan $pengerjaan): JsonResponse
    {
        if ($tolak = $this->timTerkunci($pesanan)) {
            return $tolak;
        }

        abort_unless($pengerjaan->id_pesanan === $pesanan->id_pesanan && $pengerjaan->dilepas_at === null, 404);

        $nama = $pengerjaan->mekanik?->nama ?? 'Mekanik';
        DB::transaction(fn () => $this->penugasan->lepasPembantu($pesanan, $pengerjaan));

        return response()->json([
            'status' => 'success',
            'message' => "{$nama} dilepas dari tim pesanan ini.",
        ]);
    }

    /** Alih tugas: ganti penanggung jawab, misalnya karena sakit atau dipindah ke mobil lain. */
    public function gantiPenanggungJawab(Request $request, Pesanan $pesanan): JsonResponse
    {
        if ($tolak = $this->timTerkunci($pesanan)) {
            return $tolak;
        }

        $data = $request->validate([
            'id_mekanik' => ['required', 'integer', Rule::exists('tb_mekanik', 'id_mekanik')->where('aktif', true)],
        ], [
            'id_mekanik.required' => 'Harap pilih penanggung jawab baru.',
            'id_mekanik.exists' => 'Mekanik yang dipilih tidak ditemukan atau sudah tidak aktif.',
        ]);

        $baru = DB::transaction(
            fn () => $this->penugasan->gantiPenanggungJawab($pesanan, (int) $data['id_mekanik'], $request->user()->id_user)
        );

        return response()->json([
            'status' => 'success',
            'message' => "{$baru->nama} sekarang menjadi penanggung jawab.",
        ]);
    }

    /** Tim hanya bisa diubah saat pesanan diterima atau dikerjakan. */
    private function timTerkunci(Pesanan $pesanan): ?JsonResponse
    {
        if (in_array($pesanan->status, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)) {
            return null;
        }

        return response()->json([
            'status' => 'error',
            'message' => "Tim mekanik hanya bisa diubah saat pesanan diterima atau dikerjakan. Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}.",
        ], 422);
    }
}
