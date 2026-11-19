<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexPesananRequest;
use App\Http\Requests\Api\V1\StorePesananRequest;
use App\Http\Resources\Api\V1\DetailLayananResource;
use App\Http\Resources\Api\V1\DetailSparepartResource;
use App\Http\Resources\Api\V1\PesananDetailResource;
use App\Http\Resources\Api\V1\PesananDibuatResource;
use App\Http\Resources\Api\V1\PesananRingkasResource;
use App\Http\Resources\Api\V1\RiwayatStatusResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pesanan;
use App\Services\BookingService;
use App\Services\JasaTambahanService;
use App\Services\PemeriksaanService;
use App\Services\PesananService;
use App\Services\SparepartService;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Modul pesanan / booking servis; semua akses di-scope ke pelanggan login,
 * pesanan milik orang lain menghasilkan 403 FORBIDDEN (bukan 404).
 */
class PesananController extends Controller
{
    public function __construct(
        private BookingService $bookingService,
        private PesananService $pesananService,
        private SparepartService $sparepartService,
        private JasaTambahanService $jasaTambahan,
    ) {}

    /**
     * POST /api/v1/pesanan: endpoint pusat booking.
     */
    public function store(StorePesananRequest $request): JsonResponse
    {
        $pesanan = $this->bookingService->buatPesanan(
            $request->user()->pelanggan,
            $request->validated(),
        );

        return ApiResponse::success(
            new PesananDibuatResource($pesanan),
            'Pesanan berhasil diajukan',
            201,
        );
    }

    public function garansi(Request $request, int $id): JsonResponse
    {
        $asal = $this->temukanMilikPelanggan($request, $id);
        $request->merge(['keluhan' => ValidasiNama::rapikan($request->input('keluhan'))]);
        $data = $request->validate([
            'keluhan' => ['required', 'string', 'min:10', 'max:2000', 'regex:'.ValidasiNama::POLA],
            'id_slot' => ['required', 'integer', 'exists:tb_slot_jadwal,id_slot'],
        ]);
        $data['id_mobil'] = $asal->id_mobil;
        $pesanan = $this->bookingService->buatPesanan($request->user()->pelanggan, $data, $asal);

        return ApiResponse::success(new PesananDibuatResource($pesanan), 'Pesanan berhasil diajukan', 201);
    }

    /**
     * GET /api/v1/pesanan: riwayat pesanan, terbaru dulu.
     */
    public function index(IndexPesananRequest $request): JsonResponse
    {
        $query = $this->queryPelanggan($request)
            ->with(['slot', 'mobil'])
            ->riwayat();

        if ($daftarStatus = $request->validated('status')) {
            $query->whereIn('status', $daftarStatus);
        }

        $paginator = $query->paginate($request->validated('per_page') ?? 10);
        $paginator->appends($request->query());

        return ApiResponse::paginated(
            $paginator,
            PesananRingkasResource::collection($paginator->getCollection())->resolve(),
            'Riwayat pesanan',
        );
    }

    /**
     * GET /api/v1/pesanan/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $pesanan = $this->temukanMilikPelanggan($request, $id);

        return ApiResponse::success(new PesananDetailResource($pesanan), 'Detail pesanan');
    }

    public function cekOke(Request $request, int $id, PemeriksaanService $pemeriksaan): JsonResponse
    {
        $pesanan = $this->temukanMilikPelanggan($request, $id);
        $pemeriksaan->putuskan($pesanan, $request->user()->id_user);

        return $this->show($request, $id);
    }

    public function cekBermasalah(Request $request, int $id, PemeriksaanService $pemeriksaan): JsonResponse
    {
        $pesanan = $this->temukanMilikPelanggan($request, $id);
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan'))]);
        $data = $request->validate(['alasan' => ['required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA]], [
            'alasan.required' => 'Tulis apa yang masih bermasalah.',
            'alasan.min' => 'Alasan minimal 10 karakter.',
        ]);
        $pemeriksaan->putuskan($pesanan, $request->user()->id_user, $data['alasan']);

        return $this->show($request, $id);
    }

    public function berhenti(Request $request, int $id, PemeriksaanService $pemeriksaan): JsonResponse
    {
        $pesanan = $this->temukanMilikPelanggan($request, $id);
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan'))]);
        $data = $request->validate(['alasan' => ['required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA]], [
            'alasan.required' => 'Tulis alasan berhenti dan ambil mobil.',
            'alasan.min' => 'Alasan minimal 10 karakter.',
        ]);

        $pemeriksaan->berhenti($pesanan, $request->user()->id_user, $data['alasan']);

        return ApiResponse::success(new PesananDetailResource($pesanan->fresh()->load([
            'detailLayanan.layanan', 'detailSparepart.sparepart', 'pengerjaan.mekanik',
            'pembayaran.metode', 'tesAkhir.mekanik',
        ])), 'Pesanan selesai dengan catatan');
    }

    /**
     * GET /api/v1/pesanan/{id}/riwayat-status: pelacakan status.
     */
    public function riwayatStatus(Request $request, int $id): JsonResponse
    {
        $pesanan = $this->temukanMilikPelanggan($request, $id);
        $pesanan->load(['riwayatStatus', 'pengerjaan.mekanik.keahlian']);

        // Nama tim mekanik disematkan pada entri berstatus dikerjakan.
        $namaMekanik = $pesanan->namaTimMekanik();

        $riwayat = $pesanan->riwayatStatus->map(function ($r) use ($namaMekanik) {
            $item = (new RiwayatStatusResource($r))->toArray(request());

            if ($namaMekanik !== null && $r->status === Pesanan::STATUS_DIKERJAKAN) {
                $item['mekanik'] = $namaMekanik;
            }

            return $item;
        })->values();

        return ApiResponse::success([
            'id_pesanan' => $pesanan->id_pesanan,
            'kode_pesanan' => $pesanan->kode_pesanan,
            'riwayat' => $riwayat,
        ], 'Riwayat status pesanan');
    }

    /**
     * PATCH /api/v1/pesanan/{id}/batal: hanya saat `menunggu`, kuota slot dikembalikan.
     */
    public function batal(Request $request, int $id): JsonResponse
    {
        $pesanan = $this->temukanMilikPelanggan($request, $id);

        $pesanan = $this->pesananService->batalkan($pesanan, $request->user()->id_user);

        return ApiResponse::success([
            'id_pesanan' => $pesanan->id_pesanan,
            'kode_pesanan' => $pesanan->kode_pesanan,
            'status' => $pesanan->status,
        ], 'Pesanan berhasil dibatalkan');
    }

    /**
     * POST /api/v1/pesanan/{id}/sparepart/{detail}/setujui
     */
    public function setujuiSparepart(Request $request, int $id, int $detail): JsonResponse
    {
        return $this->putuskanSparepart($request, $id, $detail, true);
    }

    /**
     * POST /api/v1/pesanan/{id}/sparepart/{detail}/tolak
     */
    public function tolakSparepart(Request $request, int $id, int $detail): JsonResponse
    {
        return $this->putuskanSparepart($request, $id, $detail, false);
    }

    private function putuskanSparepart(Request $request, int $id, int $idDetail, bool $setuju): JsonResponse
    {
        $pesanan = $this->temukanMilikPelanggan($request, $id);
        $alasan = $setuju ? null : $this->alasanPenolakan($request);
        $detail = $this->sparepartService->putuskanPersetujuan($pesanan, $idDetail, $setuju, $alasan);
        $nama = $detail->estimasiAwal() ? 'Estimasi sparepart' : 'Sparepart tambahan';

        return ApiResponse::success(
            new DetailSparepartResource($detail),
            $nama.($setuju ? ' disetujui' : ' ditolak'),
        );
    }

    /**
     * POST /api/v1/pesanan/{id}/layanan/{detail}/setujui
     */
    public function setujuiLayanan(Request $request, int $id, int $detail): JsonResponse
    {
        return $this->putuskanLayanan($request, $id, $detail, true);
    }

    /**
     * POST /api/v1/pesanan/{id}/layanan/{detail}/tolak
     */
    public function tolakLayanan(Request $request, int $id, int $detail): JsonResponse
    {
        return $this->putuskanLayanan($request, $id, $detail, false);
    }

    private function putuskanLayanan(Request $request, int $id, int $idDetail, bool $setuju): JsonResponse
    {
        $pesanan = $this->temukanMilikPelanggan($request, $id);
        $alasan = $setuju ? null : $this->alasanPenolakan($request);
        $detail = $this->jasaTambahan->putuskan($pesanan, $idDetail, $setuju, $alasan);
        $nama = $detail->estimasiAwal() ? 'Estimasi jasa' : 'Jasa tambahan';

        return ApiResponse::success(
            new DetailLayananResource($detail),
            $nama.($setuju ? ' disetujui' : ' ditolak'),
        );
    }

    /** Alasan penolakan opsional; diabaikan saat pelanggan menyetujui. */
    private function alasanPenolakan(Request $request): ?string
    {
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan')) ?: null]);

        $data = $request->validate([
            'alasan' => ['nullable', 'string', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'alasan.max' => 'Alasan penolakan maksimal :max karakter.',
            'alasan.regex' => 'Alasan penolakan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ]);

        return $data['alasan'] ?? null;
    }

    private function queryPelanggan(Request $request)
    {
        return Pesanan::untukPelanggan($request->user()->pelanggan->id_pelanggan);
    }

    /**
     * Ambil pesanan milik pelanggan login beserta relasi detailnya.
     *
     * @throws ApiException
     */
    private function temukanMilikPelanggan(Request $request, int $id): Pesanan
    {
        $pesanan = Pesanan::with([
            'mobil', 'slot', 'detailLayanan.layanan',
            'detailSparepart.sparepart', 'pengerjaan.mekanik.keahlian',
            'riwayatStatus', 'pembayaran.metode',
        ])->find($id);

        if ($pesanan === null) {
            throw new ApiException('Pesanan tidak ditemukan.', 'NOT_FOUND', 404, ['kode' => 'NOT_FOUND']);
        }

        if ($pesanan->id_pelanggan !== $request->user()->pelanggan->id_pelanggan) {
            throw new ApiException(
                'Anda tidak berhak mengakses pesanan ini.',
                'FORBIDDEN',
                403,
                ['kode' => 'FORBIDDEN'],
            );
        }

        return $pesanan;
    }
}
