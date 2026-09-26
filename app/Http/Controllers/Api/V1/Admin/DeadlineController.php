<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\RescheduleDeadlineRequest;
use App\Http\Requests\Api\V1\Admin\StoreDeadlineRequest;
use App\Http\Responses\ApiResponse;
use App\Models\JadwalPesanan;
use App\Models\Pesanan;
use App\Services\DeadlineService;
use App\Support\WaktuBisnis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Pengelolaan deadline servis oleh admin (PRD fitur deadline § 7.3, § 7.4).
 * Berada di bawah /api/v1/admin dan dijaga middleware `api.role:admin,pemilik`,
 * karena pelanggan tidak boleh menetapkan atau mengubah deadline.
 *
 * Otorisasi tetap memakai policy (bukan sekadar cek role) supaya aturan
 * kepemilikan dan status pesanan ikut ditegakkan di satu tempat.
 */
class DeadlineController extends Controller
{
    public function __construct(private DeadlineService $deadlineService) {}

    /**
     * POST /api/v1/admin/pesanan/{id}/deadline
     *
     * Menetapkan deadline pertama. Idempoten bila `idempotency_key` dikirim.
     */
    public function store(StoreDeadlineRequest $request, int $id): JsonResponse
    {
        $pesanan = $this->temukan($id);
        Gate::authorize('setDeadline', $pesanan);

        $jadwal = $this->deadlineService->setDeadline(
            pesanan: $pesanan,
            target: WaktuBisnis::parseApiDateTime($request->validated('target_selesai_at')),
            threshold: $request->validated('red_threshold_minutes'),
            idUser: $request->user()->id_user,
            idempotencyKey: $request->validated('idempotency_key'),
        );

        return ApiResponse::success(
            $this->bentukPayload($pesanan->refresh(), $jadwal),
            'Deadline servis ditetapkan',
            201,
        );
    }

    /**
     * POST /api/v1/admin/pesanan/{id}/reschedule
     */
    public function reschedule(RescheduleDeadlineRequest $request, int $id): JsonResponse
    {
        $pesanan = $this->temukan($id);
        Gate::authorize('reschedule', $pesanan);

        $jadwal = $this->deadlineService->reschedule(
            pesanan: $pesanan,
            target: WaktuBisnis::parseApiDateTime($request->validated('target_selesai_at')),
            threshold: $request->validated('red_threshold_minutes')
                ?? DeadlineService::THRESHOLD_DEFAULT,
            alasan: $request->validated('alasan'),
            expectedVersi: (int) $request->validated('expected_deadline_version'),
            idUser: $request->user()->id_user,
            idempotencyKey: $request->validated('idempotency_key'),
        );

        return ApiResponse::success(
            $this->bentukPayload($pesanan->refresh(), $jadwal),
            'Deadline servis dijadwalkan ulang',
        );
    }

    /**
     * GET /api/v1/admin/pesanan/{id}/deadline
     *
     * Deadline aktif beserta riwayat seluruh versinya — dipakai admin untuk
     * menelusuri kenapa sebuah target berubah.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $pesanan = $this->temukan($id);
        Gate::authorize('lihat', $pesanan);

        $pesanan->load('jadwalPesanan.dibuatOleh');

        return ApiResponse::success([
            'id_pesanan' => $pesanan->id_pesanan,
            'kode_pesanan' => $pesanan->kode_pesanan,
            'status' => $pesanan->status,
            'deadline' => $this->deadlineService->hitungCountdown($pesanan),
            'riwayat' => $pesanan->jadwalPesanan
                ->sortBy('versi')
                ->map(fn (JadwalPesanan $jadwal) => [
                    'versi' => $jadwal->versi,
                    'target_selesai_at' => $jadwal->target_selesai_at->clone()->utc()->toIso8601ZuluString(),
                    'red_threshold_minutes' => $jadwal->red_threshold_minutes,
                    'jenis_perubahan' => $jadwal->jenis_perubahan,
                    'alasan' => $jadwal->alasan,
                    'berlaku_mulai_at' => $jadwal->berlaku_mulai_at->clone()->utc()->toIso8601ZuluString(),
                    'berlaku_sampai_at' => $jadwal->berlaku_sampai_at?->clone()->utc()->toIso8601ZuluString(),
                    'aktif' => $jadwal->berlaku_sampai_at === null,
                    'dicatat_oleh' => $jadwal->dibuatOleh?->name,
                ])
                ->values(),
        ], 'Deadline pesanan');
    }

    /**
     * GET /api/v1/admin/pesanan/overdue
     *
     * Overdue adalah kondisi TURUNAN: status non-terminal + deadline lewat.
     * Dipaginasi agar tidak pernah menarik seluruh tabel (PRD § 7.5).
     */
    public function overdue(Request $request): JsonResponse
    {
        $perHalaman = (int) $request->query('per_page', 15);
        $perHalaman = max(1, min(100, $perHalaman));

        $paginator = Pesanan::with(['pelanggan', 'mobil', 'pengerjaan.mekanik'])
            ->whereNotIn('status', [
                Pesanan::STATUS_SELESAI,
                Pesanan::STATUS_DITOLAK,
                Pesanan::STATUS_DIBATALKAN,
            ])
            ->whereNotNull('target_selesai_at')
            ->where('target_selesai_at', '<', now())
            ->orderBy('target_selesai_at')
            ->paginate($perHalaman);

        $paginator->appends($request->query());

        $data = $paginator->getCollection()
            ->map(fn (Pesanan $pesanan) => [
                'id_pesanan' => $pesanan->id_pesanan,
                'kode_pesanan' => $pesanan->kode_pesanan,
                'status' => $pesanan->status,
                'pelanggan' => $pesanan->pelanggan?->nama,
                'mekanik' => $pesanan->pengerjaan->first()?->mekanik?->nama,
                'target_selesai_at' => $pesanan->target_selesai_at?->clone()->utc()->toIso8601ZuluString(),
                'remaining_seconds' => 0,
                'deadline_version' => (int) $pesanan->deadline_version,
            ])
            ->values();

        return ApiResponse::paginated($paginator, $data, 'Daftar pesanan melewati deadline');
    }

    /**
     * Ambil pesanan; biarkan ModelNotFoundException dirender sebagai 404
     * dengan envelope standar.
     */
    private function temukan(int $id): Pesanan
    {
        return Pesanan::findOrFail($id);
    }

    /**
     * Bentuk payload respons yang sama untuk set & reschedule (PRD § 7.3).
     *
     * @return array<string, mixed>
     */
    private function bentukPayload(Pesanan $pesanan, JadwalPesanan $jadwal): array
    {
        $countdown = $this->deadlineService->hitungCountdown($pesanan);

        return [
            'id_pesanan' => $pesanan->id_pesanan,
            'kode_pesanan' => $pesanan->kode_pesanan,
            'deadline_version' => $jadwal->versi,
            'target_selesai_at' => $jadwal->target_selesai_at->clone()->utc()->toIso8601ZuluString(),
            'red_threshold_at' => $jadwal->redThresholdAt()->utc()->toIso8601ZuluString(),
            'red_threshold_minutes' => $jadwal->red_threshold_minutes,
            'state' => $countdown['state'] ?? null,
            'timezone' => config('app.business_timezone'),
        ];
    }
}
