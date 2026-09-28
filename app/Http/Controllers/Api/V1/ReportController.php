<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Pesanan;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /**
     * GET /api/v1/reports/transactions
     *
     * Orders are dated by tb_pesanan.waktu_pesan. Amount is the stored order
     * total of `selesai` orders only, not a recalculation from mutable
     * master-price tables; order counts still cover every status.
     */
    public function transactions(ReportRequest $request): JsonResponse
    {
        $range = $request->range();
        $statusRows = Pesanan::query()
            ->whereBetween('waktu_pesan', [$range['start_utc'], $range['end_utc']])
            ->select('status')
            ->selectRaw('COUNT(*) AS aggregate_count, COALESCE(SUM(total_biaya), 0) AS aggregate_amount')
            ->groupBy('status')
            ->get();
        $rows = Pesanan::query()
            ->whereBetween('waktu_pesan', [$range['start_utc'], $range['end_utc']])
            ->select(['status', 'waktu_pesan', 'total_biaya'])
            ->get();

        $statusTotals = array_fill_keys($this->orderStatuses(), 0);
        $totalAmount = 0.0;
        foreach ($statusRows as $row) {
            $statusTotals[(string) $row->status] = (int) $row->aggregate_count;

            // Pendapatan hanya dari servis yang benar-benar selesai; pesanan
            // menunggu, ditolak, atau dibatalkan tidak menghasilkan uang.
            if ((string) $row->status === Pesanan::STATUS_SELESAI) {
                $totalAmount += (float) $row->aggregate_amount;
            }
        }

        $daily = $this->dailySkeleton($range['start'], $range['end'], function (): array {
            return [
                'orders' => 0,
                'amount' => 0.0,
                'by_status' => array_fill_keys($this->orderStatuses(), 0),
            ];
        });
        foreach ($rows as $row) {
            $date = $this->localDate($row->waktu_pesan, $range['timezone']);
            if (! isset($daily[$date])) {
                continue;
            }
            $daily[$date]['orders']++;
            if ((string) $row->status === Pesanan::STATUS_SELESAI) {
                $daily[$date]['amount'] += (float) $row->total_biaya;
            }
            $daily[$date]['by_status'][(string) $row->status] = ($daily[$date]['by_status'][(string) $row->status] ?? 0) + 1;
        }

        $completed = $statusTotals[Pesanan::STATUS_SELESAI] ?? 0;
        $cancelled = ($statusTotals[Pesanan::STATUS_DIBATALKAN] ?? 0) + ($statusTotals[Pesanan::STATUS_DITOLAK] ?? 0);

        return ApiResponse::success([
            'period' => $this->period($range),
            'summary' => [
                'total_orders' => array_sum($statusTotals),
                'total_amount' => round($totalAmount, 2),
                'orders_by_status' => $statusTotals,
                'completed_orders' => $completed,
                'cancelled_orders' => $cancelled,
            ],
            'daily' => $this->formatDaily($daily),
        ], 'Rekap transaksi berhasil dimuat');
    }

    /**
     * GET /api/v1/reports/productivity
     *
     * A productivity item is a pengerjaan with waktu_mulai. Its status is
     * read from the related order in one join, avoiding per-row relations.
     */
    public function productivity(ReportRequest $request): JsonResponse
    {
        $range = $request->range();
        $statusRows = DB::table('tb_pengerjaan')
            ->join('tb_pesanan', 'tb_pesanan.id_pesanan', '=', 'tb_pengerjaan.id_pesanan')
            ->whereNotNull('tb_pengerjaan.waktu_mulai')
            ->whereBetween('tb_pengerjaan.waktu_mulai', [$range['start_utc'], $range['end_utc']])
            ->select('tb_pesanan.status')
            ->selectRaw('COUNT(*) AS aggregate_count')
            ->groupBy('tb_pesanan.status')
            ->get();
        $rows = DB::table('tb_pengerjaan')
            ->join('tb_pesanan', 'tb_pesanan.id_pesanan', '=', 'tb_pengerjaan.id_pesanan')
            ->whereNotNull('tb_pengerjaan.waktu_mulai')
            ->whereBetween('tb_pengerjaan.waktu_mulai', [$range['start_utc'], $range['end_utc']])
            ->select(['tb_pengerjaan.waktu_mulai', 'tb_pesanan.status'])
            ->get();

        $statusTotals = array_fill_keys($this->orderStatuses(), 0);
        foreach ($statusRows as $row) {
            $statusTotals[(string) $row->status] = (int) $row->aggregate_count;
        }
        $daily = $this->dailySkeleton($range['start'], $range['end'], function (): array {
            return [
                'jobs' => 0,
                'by_status' => array_fill_keys($this->orderStatuses(), 0),
            ];
        });
        foreach ($rows as $row) {
            $date = $this->localDate($row->waktu_mulai, $range['timezone']);
            if (! isset($daily[$date])) {
                continue;
            }
            $status = (string) $row->status;
            $daily[$date]['jobs']++;
            $daily[$date]['by_status'][$status] = ($daily[$date]['by_status'][$status] ?? 0) + 1;
        }

        return ApiResponse::success([
            'period' => $this->period($range),
            'summary' => [
                'total_jobs' => array_sum($statusTotals),
                'completed_jobs' => $statusTotals[Pesanan::STATUS_SELESAI] ?? 0,
                'jobs_by_status' => $statusTotals,
            ],
            'daily' => $this->formatDaily($daily),
        ], 'Produktivitas berhasil dimuat');
    }

    /**
     * GET /api/v1/reports/non-cash-ratio
     *
     * Only verified payments (status_bayar=lunas) with a payment method are
     * counted. Non-cash means every method whose jenis is not tunai.
     */
    public function nonCashRatio(ReportRequest $request): JsonResponse
    {
        $range = $request->range();
        $paymentQuery = DB::table('tb_pembayaran')
            ->join('tb_metode_bayar', 'tb_metode_bayar.id_metode', '=', 'tb_pembayaran.id_metode')
            ->where('tb_pembayaran.status_bayar', 'lunas')
            ->whereNotNull('tb_pembayaran.waktu_bayar')
            ->whereBetween('tb_pembayaran.waktu_bayar', [$range['start_utc'], $range['end_utc']]);
        $typeRows = (clone $paymentQuery)
            ->select('tb_metode_bayar.jenis AS payment_type')
            ->selectRaw('COUNT(*) AS aggregate_count, COALESCE(SUM(tb_pembayaran.jumlah), 0) AS aggregate_amount')
            ->groupBy('tb_metode_bayar.jenis')
            ->get();
        $rows = $paymentQuery
            ->select(['tb_pembayaran.waktu_bayar', 'tb_pembayaran.jumlah', 'tb_metode_bayar.jenis AS payment_type'])
            ->get();

        $byType = ['tunai' => 0, 'transfer' => 0];
        $amountByType = ['tunai' => 0.0, 'transfer' => 0.0];
        foreach ($typeRows as $row) {
            $type = (string) $row->payment_type;
            $byType[$type] = (int) $row->aggregate_count;
            $amountByType[$type] = (float) $row->aggregate_amount;
        }
        $totalTransactions = array_sum($byType);
        $nonCashTransactions = $totalTransactions - ($byType['tunai'] ?? 0);
        $daily = $this->dailySkeleton($range['start'], $range['end'], function (): array {
            return [
                'transactions' => 0,
                'amount' => 0.0,
                'cash_transactions' => 0,
                'non_cash_transactions' => 0,
                'non_cash_ratio' => 0.0,
                'by_type' => ['tunai' => 0, 'transfer' => 0],
            ];
        });
        foreach ($rows as $row) {
            $date = $this->localDate($row->waktu_bayar, $range['timezone']);
            if (! isset($daily[$date])) {
                continue;
            }
            $type = (string) $row->payment_type;
            $daily[$date]['transactions']++;
            $daily[$date]['amount'] += (float) $row->jumlah;
            $daily[$date]['by_type'][$type] = ($daily[$date]['by_type'][$type] ?? 0) + 1;
            if ($type === 'tunai') {
                $daily[$date]['cash_transactions']++;
            } else {
                $daily[$date]['non_cash_transactions']++;
            }
        }
        foreach ($daily as &$item) {
            $item['non_cash_ratio'] = $item['transactions'] === 0
                ? 0.0
                : round(($item['non_cash_transactions'] / $item['transactions']) * 100, 2);
        }
        unset($item);

        return ApiResponse::success([
            'period' => $this->period($range),
            'summary' => [
                'total_transactions' => $totalTransactions,
                'total_amount' => round(array_sum($amountByType), 2),
                'cash_transactions' => $byType['tunai'] ?? 0,
                'non_cash_transactions' => $nonCashTransactions,
                'non_cash_ratio' => $totalTransactions === 0 ? 0.0 : round(($nonCashTransactions / $totalTransactions) * 100, 2),
                'by_type' => $byType,
            ],
            'daily' => $this->formatDaily($daily),
        ], 'Rasio transaksi non-tunai berhasil dimuat');
    }

    /**
     * @return list<string>
     */
    private function orderStatuses(): array
    {
        return [
            Pesanan::STATUS_MENUNGGU,
            Pesanan::STATUS_DITERIMA,
            Pesanan::STATUS_DITOLAK,
            Pesanan::STATUS_DIKERJAKAN,
            Pesanan::STATUS_SELESAI,
            Pesanan::STATUS_DIBATALKAN,
        ];
    }

    /**
     * @param  callable(): array<string, mixed>  $factory
     * @return array<string, array<string, mixed>>
     */
    private function dailySkeleton(CarbonImmutable $start, CarbonImmutable $end, callable $factory): array
    {
        $daily = [];
        for ($day = $start->startOfDay(); $day->lte($end); $day = $day->addDay()) {
            $daily[$day->toDateString()] = ['date' => $day->toDateString()] + $factory();
        }

        return $daily;
    }

    /**
     * @param  array<string, array<string, mixed>>  $daily
     * @return list<array<string, mixed>>
     */
    private function formatDaily(array $daily): array
    {
        foreach ($daily as &$item) {
            if (array_key_exists('amount', $item)) {
                $item['amount'] = round((float) $item['amount'], 2);
            }
        }
        unset($item);

        return array_values($daily);
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, timezone: string}  $range
     * @return array{start: string, end: string, timezone: string}
     */
    private function period(array $range): array
    {
        return [
            'start' => $range['start']->toDateString(),
            'end' => $range['end']->toDateString(),
            'timezone' => $range['timezone'],
        ];
    }

    private function localDate(mixed $timestamp, string $timezone): string
    {
        return CarbonImmutable::parse((string) $timestamp, 'UTC')->setTimezone($timezone)->toDateString();
    }
}
