<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Services\JasaTambahanService;
use App\Services\SparepartService;
use App\Support\ValidasiNama;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin mencatat jawaban persetujuan yang disampaikan pelanggan lewat telepon,
 * atau menolak item bila pelanggan tidak bisa dihubungi.
 */
class JawabanPersetujuanController extends Controller
{
    public function layanan(Request $request, Pesanan $pesanan, int $detail, JasaTambahanService $jasa): JsonResponse
    {
        return $this->catat($request, $pesanan, fn (bool $setuju, ?string $alasan) => $jasa->putuskan($pesanan, $detail, $setuju, $alasan, true));
    }

    public function sparepart(Request $request, Pesanan $pesanan, int $detail, SparepartService $sparepart): JsonResponse
    {
        return $this->catat($request, $pesanan, fn (bool $setuju, ?string $alasan) => $sparepart->putuskanPersetujuan($pesanan, $detail, $setuju, $alasan, true));
    }

    /** @param  callable(bool, ?string): Model  $putuskan */
    private function catat(Request $request, Pesanan $pesanan, callable $putuskan): JsonResponse
    {
        if (! in_array($pesanan->status, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)) {
            return response()->json(['status' => 'error', 'message' => "Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}, jawaban tidak dapat dicatat."], 422);
        }

        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan')) ?: null]);
        $setuju = $request->boolean('setuju');
        $data = $request->validate([
            'setuju' => ['required', 'boolean'],
            'alasan' => [$setuju ? 'nullable' : 'required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'alasan.required' => 'Tulis alasan penolakan, misalnya pelanggan menolak lewat telepon atau tidak bisa dihubungi.',
            'alasan.min' => 'Alasan minimal :min karakter.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'alasan.regex' => 'Alasan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ]);

        try {
            $detail = $putuskan($setuju, $setuju ? null : $data['alasan']);
        } catch (ApiException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], $e->getStatus());
        }

        return response()->json([
            'status' => 'success',
            'message' => "{$detail->namaItem()} dicatat ".($setuju ? 'disetujui' : 'ditolak').' pelanggan.',
        ]);
    }
}
