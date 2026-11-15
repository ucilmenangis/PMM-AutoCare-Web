<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMobilRequest;
use App\Http\Requests\Api\V1\UpdateMobilRequest;
use App\Http\Resources\Api\V1\MobilResource;
use App\Http\Responses\ApiResponse;
use App\Models\Mobil;
use App\Models\Pesanan;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Data mobil pelanggan yang login; mobil milik pelanggan lain tidak boleh
 * terlihat maupun terubah.
 */
class MobilController extends Controller
{
    /**
     * GET /api/v1/mobil
     */
    public function index(Request $request): JsonResponse
    {
        $mobil = $this->queryPelanggan($request)->orderBy('id_mobil')->get();

        return ApiResponse::success(MobilResource::collection($mobil), 'Daftar mobil');
    }

    /**
     * POST /api/v1/mobil
     */
    public function store(StoreMobilRequest $request): JsonResponse
    {
        $mobil = Mobil::create([
            ...$request->validated(),
            'id_pelanggan' => $request->user()->pelanggan->id_pelanggan,
        ]);

        return ApiResponse::success(new MobilResource($mobil), 'Mobil berhasil ditambahkan', 201);
    }

    /**
     * PUT /api/v1/mobil/{id}
     */
    public function update(UpdateMobilRequest $request, int $id): JsonResponse
    {
        $mobil = $this->temukanMilikPelanggan($request, $id);

        $this->pastikanPlatBolehDiubah($mobil, (string) $request->input('plat_nomor'));

        $mobil->update($request->validated());

        return ApiResponse::success(new MobilResource($mobil), 'Mobil berhasil diperbarui');
    }

    /**
     * DELETE /api/v1/mobil/{id}
     *
     * Hanya mobil tanpa pesanan sama sekali, karena menghapus mobil ikut menghapus riwayat pesanannya.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $mobil = $this->temukanMilikPelanggan($request, $id);

        if (Pesanan::where('id_mobil', $mobil->id_mobil)->exists()) {
            throw new ApiException(
                "Mobil {$mobil->plat_nomor} sudah punya riwayat servis dan tidak dapat dihapus.",
                'MOBIL_PUNYA_RIWAYAT',
                422,
                ['kode' => 'MOBIL_PUNYA_RIWAYAT'],
            );
        }

        $mobil->delete();

        return ApiResponse::success(null, 'Mobil berhasil dihapus');
    }

    /**
     * Plat dipakai pada nota pesanan yang masih berjalan, jadi tidak boleh
     * diganti selama ada pesanan aktif. Kolom lain tetap boleh diubah.
     */
    private function pastikanPlatBolehDiubah(Mobil $mobil, string $platBaru): void
    {
        // Beda spasi saja dianggap plat yang sama.
        if (ValidasiNama::kunciPlat($platBaru) === ValidasiNama::kunciPlat($mobil->plat_nomor)) {
            return;
        }

        $kodePesanan = Pesanan::where('id_mobil', $mobil->id_mobil)
            ->whereIn('status', Pesanan::STATUS_AKTIF)
            ->value('kode_pesanan');

        if ($kodePesanan === null) {
            return;
        }

        throw new ApiException(
            "Plat nomor tidak dapat diubah karena mobil ini masih memiliki pesanan aktif ({$kodePesanan}). "
                .'Selesaikan atau batalkan pesanan tersebut terlebih dahulu.',
            'MOBIL_SEDANG_DIPESAN',
            422,
            ['kode' => 'MOBIL_SEDANG_DIPESAN', 'kode_pesanan' => $kodePesanan],
        );
    }

    /**
     * Query mobil milik pelanggan yang login.
     */
    private function queryPelanggan(Request $request)
    {
        return Mobil::where('id_pelanggan', $request->user()->pelanggan->id_pelanggan);
    }

    /**
     * Ambil mobil milik pelanggan login, atau lempar FORBIDDEN bila ada
     * tapi bukan miliknya.
     */
    private function temukanMilikPelanggan(Request $request, int $id): Mobil
    {
        $mobil = Mobil::find($id);

        if ($mobil === null) {
            throw new ApiException('Mobil tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
        }

        if ($mobil->id_pelanggan !== $request->user()->pelanggan->id_pelanggan) {
            throw new ApiException(
                'Anda tidak berhak mengakses mobil ini.',
                'FORBIDDEN',
                403,
                ['kode' => 'FORBIDDEN'],
            );
        }

        return $mobil;
    }
}
