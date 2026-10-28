<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Halaman laporan owner untuk panel web. Hanya membaca data — pemilik
 * bengkel boleh membuka, tetapi tidak ada aksi ubah di sini.
 */
class LaporanController extends Controller
{
    public function __construct(private ReportService $reportService) {}

    public function index(Request $request): View
    {
        $data = $request->validate([
            'mulai' => ['nullable', 'date_format:Y-m-d'],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ], [
            'mulai.date_format' => 'Tanggal mulai harus berformat YYYY-MM-DD.',
            'selesai.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'selesai.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ]);

        $rentang = $this->reportService->rentang($data['mulai'] ?? null, $data['selesai'] ?? null);

        $this->pastikanRentangMasukAkal($rentang);

        $transaksi = $this->reportService->transaksi($rentang);
        $produktivitas = $this->reportService->produktivitas($rentang);
        $rasioNonTunai = $this->reportService->rasioNonTunai($rentang);

        return view('laporan.index', [
            'transaksi' => $transaksi,
            'produktivitas' => $produktivitas,
            'rasioNonTunai' => $rasioNonTunai,
            'harian' => $this->gabungHarian($transaksi, $produktivitas, $rasioNonTunai),
            'rentang' => [
                'mulai' => $rentang['start']->toDateString(),
                'selesai' => $rentang['end']->toDateString(),
                'label' => $rentang['start']->translatedFormat('d M Y')
                    .' – '.$rentang['end']->translatedFormat('d M Y'),
            ],
        ]);
    }

    /**
     * Tolak tanggal masa depan dan rentang lebih dari 366 hari, sama
     * dengan aturan API agar hasil web dan mobile tidak berbeda.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, timezone: string}  $rentang
     */
    private function pastikanRentangMasukAkal(array $rentang): void
    {
        $hariIni = CarbonImmutable::now($rentang['timezone'])->startOfDay();

        if ($rentang['start']->isAfter($hariIni)) {
            throw ValidationException::withMessages([
                'mulai' => 'Tanggal mulai laporan tidak boleh di masa depan.',
            ]);
        }

        // `end` sudah digeser ke 23:59:59, jadi bandingkan tanggalnya saja.
        if ($rentang['end']->startOfDay()->isAfter($hariIni)) {
            throw ValidationException::withMessages([
                'selesai' => 'Tanggal akhir laporan tidak boleh di masa depan.',
            ]);
        }

        if ($rentang['start']->diffInDays($rentang['end']) + 1 > 366) {
            throw ValidationException::withMessages([
                'selesai' => 'Rentang laporan maksimal 366 hari.',
            ]);
        }
    }

    /**
     * Gabungkan tiga laporan per tanggal agar tabel cukup satu.
     *
     * @param  array<string, mixed>  $transaksi
     * @param  array<string, mixed>  $produktivitas
     * @param  array<string, mixed>  $rasioNonTunai
     * @return list<array<string, mixed>>
     */
    private function gabungHarian(array $transaksi, array $produktivitas, array $rasioNonTunai): array
    {
        $kerjaPerTanggal = collect($produktivitas['harian'])->keyBy('tanggal');
        $bayarPerTanggal = collect($rasioNonTunai['harian'])->keyBy('tanggal');

        return array_map(function (array $baris) use ($kerjaPerTanggal, $bayarPerTanggal): array {
            $kerja = $kerjaPerTanggal[$baris['tanggal']] ?? [];
            $bayar = $bayarPerTanggal[$baris['tanggal']] ?? [];

            return [
                'tanggal' => $baris['tanggal'],
                'pesanan' => $baris['pesanan'],
                'pesanan_selesai' => $baris['per_status']['selesai'] ?? 0,
                'pendapatan' => $baris['pendapatan'],
                'pengerjaan' => $kerja['pengerjaan'] ?? 0,
                'transaksi' => $bayar['transaksi'] ?? 0,
                'rasio_non_tunai' => $bayar['rasio_non_tunai'] ?? 0.0,
            ];
        }, $transaksi['harian']);
    }
}
