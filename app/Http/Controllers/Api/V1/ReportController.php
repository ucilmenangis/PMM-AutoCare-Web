<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportRequest;
use App\Http\Responses\ApiResponse;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

/**
 * Owner report API. Perhitungan ada di ReportService agar halaman web
 * memakai aturan yang sama persis.
 */
class ReportController extends Controller
{
    public function __construct(private ReportService $reportService) {}

    /** GET /api/v1/reports/transactions */
    public function transactions(ReportRequest $request): JsonResponse
    {
        $laporan = $this->reportService->transaksi(
            $this->reportService->rentang($request->input('start'), $request->input('end')),
        );

        return ApiResponse::success([
            'period' => $laporan['periode'],
            'summary' => [
                'total_orders' => $laporan['ringkasan']['total_pesanan'],
                'total_amount' => $laporan['ringkasan']['total_pendapatan'],
                'orders_by_status' => $laporan['ringkasan']['pesanan_per_status'],
                'completed_orders' => $laporan['ringkasan']['pesanan_selesai'],
                'cancelled_orders' => $laporan['ringkasan']['pesanan_batal'],
            ],
            'daily' => array_map(fn (array $baris): array => [
                'date' => $baris['tanggal'],
                'orders' => $baris['pesanan'],
                'amount' => $baris['pendapatan'],
                'by_status' => $baris['per_status'],
            ], $laporan['harian']),
        ], 'Rekap transaksi berhasil dimuat');
    }

    /** GET /api/v1/reports/productivity */
    public function productivity(ReportRequest $request): JsonResponse
    {
        $laporan = $this->reportService->produktivitas(
            $this->reportService->rentang($request->input('start'), $request->input('end')),
        );

        return ApiResponse::success([
            'period' => $laporan['periode'],
            'summary' => [
                'total_jobs' => $laporan['ringkasan']['total_pengerjaan'],
                'completed_jobs' => $laporan['ringkasan']['pengerjaan_selesai'],
                'jobs_by_status' => $laporan['ringkasan']['pengerjaan_per_status'],
            ],
            'daily' => array_map(fn (array $baris): array => [
                'date' => $baris['tanggal'],
                'jobs' => $baris['pengerjaan'],
                'by_status' => $baris['per_status'],
            ], $laporan['harian']),
        ], 'Produktivitas berhasil dimuat');
    }

    /** GET /api/v1/reports/non-cash-ratio */
    public function nonCashRatio(ReportRequest $request): JsonResponse
    {
        $laporan = $this->reportService->rasioNonTunai(
            $this->reportService->rentang($request->input('start'), $request->input('end')),
        );

        return ApiResponse::success([
            'period' => $laporan['periode'],
            'summary' => [
                'total_transactions' => $laporan['ringkasan']['total_transaksi'],
                'total_amount' => $laporan['ringkasan']['total_nominal'],
                'cash_transactions' => $laporan['ringkasan']['transaksi_tunai'],
                'non_cash_transactions' => $laporan['ringkasan']['transaksi_non_tunai'],
                'non_cash_ratio' => $laporan['ringkasan']['rasio_non_tunai'],
                'by_type' => [
                    'tunai' => $laporan['ringkasan']['transaksi_tunai'],
                    'transfer' => $laporan['ringkasan']['transaksi_non_tunai'],
                ],
            ],
            'daily' => array_map(fn (array $baris): array => [
                'date' => $baris['tanggal'],
                'transactions' => $baris['transaksi'],
                'amount' => $baris['nominal'],
                'cash_transactions' => $baris['tunai'],
                'non_cash_transactions' => $baris['non_tunai'],
                'non_cash_ratio' => $baris['rasio_non_tunai'],
                'by_type' => [
                    'tunai' => $baris['tunai'],
                    'transfer' => $baris['non_tunai'],
                ],
            ], $laporan['harian']),
        ], 'Rasio transaksi non-tunai berhasil dimuat');
    }
}
