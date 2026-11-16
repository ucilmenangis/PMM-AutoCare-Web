<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\DashboardResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pesanan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beranda mobile: satu endpoint ringkas untuk layar utama pelanggan.
 */
class DashboardController extends Controller
{
    private const STATUS_AKTIF = [
        Pesanan::STATUS_MENUNGGU,
        Pesanan::STATUS_DITERIMA,
        Pesanan::STATUS_DIKERJAKAN,
        Pesanan::STATUS_SIAP_DICEK,
    ];

    /**
     * GET /api/v1/dashboard
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->isPelanggan()) {
            return ApiResponse::error(
                'Akun ini tidak terdaftar sebagai pelanggan',
                403,
                ['kode' => 'FORBIDDEN'],
            );
        }

        $pelanggan = $user->pelanggan()->firstOrFail();

        $servisAktif = Pesanan::untukPelanggan($pelanggan->id_pelanggan)
            ->whereIn('status', self::STATUS_AKTIF)
            ->orderByDesc('waktu_pesan')
            ->with(['mobil', 'riwayatStatus'])
            ->first();

        $riwayat = Pesanan::untukPelanggan($pelanggan->id_pelanggan)
            ->where('status', Pesanan::STATUS_SELESAI)
            ->orderByDesc('waktu_pesan')
            ->with('mobil')
            ->take(3)
            ->get();

        $data = new DashboardResource([
            'pelanggan' => $pelanggan,
            'servis_aktif' => $servisAktif,
            'riwayat' => $riwayat,
        ]);

        return ApiResponse::success($data, 'Beranda berhasil dimuat');
    }
}
