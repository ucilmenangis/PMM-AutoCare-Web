<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Services\JasaTambahanService;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Jasa hasil pemeriksaan: estimasi awal saat diterima, atau tambahan saat
 * dikerjakan; keduanya menunggu persetujuan pelanggan sebelum masuk tagihan.
 */
class JasaTambahanController extends Controller
{
    public function __construct(private JasaTambahanService $jasaTambahan) {}

    public function store(Request $request, Pesanan $pesanan): JsonResponse
    {
        if (! in_array($pesanan->status, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)) {
            return $this->tolak("Jasa hanya dapat dicatat saat pesanan diterima atau dikerjakan. Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}. "
                .'Sebelum diterima, ubah layanan lewat Ubah Pesanan.');
        }

        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan')) ?: null]);

        $data = $request->validate([
            'id_layanan' => [
                'required', 'integer',
                Rule::exists('tb_jenis_layanan', 'id_layanan')->where('aktif', true),
                Rule::unique('tb_detail_layanan', 'id_layanan')->where('id_pesanan', $pesanan->id_pesanan),
            ],
            'alasan' => ['required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'id_layanan.required' => 'Harap pilih jasa tambahan.',
            'id_layanan.exists' => 'Jasa yang dipilih tidak ditemukan atau sudah tidak aktif.',
            'id_layanan.unique' => 'Jasa ini sudah ada di pesanan.',
            'alasan.required' => 'Tulis alasan jasa ini, supaya pelanggan tahu kenapa perlu dikerjakan.',
            'alasan.min' => 'Alasan minimal :min karakter.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'alasan.regex' => 'Alasan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ]);

        $detail = $this->jasaTambahan->tambah($pesanan, (int) $data['id_layanan'], $data['alasan']);

        return response()->json([
            'status' => 'success',
            'message' => "{$detail->namaItem()} dicatat dan menunggu persetujuan pelanggan. Total bertambah setelah disetujui.",
        ]);
    }

    public function destroy(Pesanan $pesanan, int $detail): JsonResponse
    {
        if (! in_array($pesanan->status, [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN], true)) {
            return $this->tolak("Pesanan {$pesanan->kode_pesanan} berstatus {$pesanan->status}, jasa tidak dapat diubah.");
        }

        $hapus = $this->jasaTambahan->hapus($pesanan, $detail);

        return response()->json(['status' => 'success', 'message' => "Jasa tambahan {$hapus->namaItem()} dibatalkan."]);
    }

    private function tolak(string $pesan): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $pesan], 422);
    }
}
