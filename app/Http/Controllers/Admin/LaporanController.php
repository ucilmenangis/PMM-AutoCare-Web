<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Support\WaktuBisnis;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman laporan owner untuk panel web. Hanya membaca data; pemilik
 * bengkel boleh membuka, admin tidak.
 */
class LaporanController extends Controller
{
    public function __construct(private ReportService $reportService) {}

    /**
     * Filter ditolak ditampilkan di halaman yang sama dengan periode bawaan;
     * redirect bisa berputar ke URL yang sama saat halaman dibuka ulang.
     */
    public function index(Request $request): View
    {
        $hasil = $this->rentangLaporan($request);
        $data = $this->dataLaporan($hasil['rentang']);
        $data['grafik'] = $this->reportService->grafik($hasil['rentang'], $data['transaksi']);

        return view('laporan.index', $data)->withErrors($hasil['galat']);
    }

    /**
     * Unduh PDF. Rentang tidak valid tidak menerbitkan file: kembali ke halaman
     * laporan dengan pesan yang sama, supaya tidak ada PDF berisi galat.
     */
    public function pdf(Request $request): Response
    {
        $hasil = $this->rentangLaporan($request);
        $galat = $hasil['galat'];

        if ($galat->isEmpty() && $this->reportService->melebihiBatasPdf($hasil['rentang'])) {
            $galat->add('selesai', 'Rentang PDF maksimal '.ReportService::RENTANG_PDF_MAKS_BULAN.' bulan.');
        }

        if ($galat->isNotEmpty()) {
            return redirect()
                ->route('admin.laporan.index', array_filter($request->only(['mulai', 'selesai'])))
                ->withErrors($galat);
        }

        $data = $this->dataLaporan($hasil['rentang']);
        $data['dibuat_pada'] = WaktuBisnis::sekarang()->translatedFormat('d M Y H:i');
        $data['dibuat_oleh'] = (string) $request->user()?->name;

        return $this->unduhPdf($data);
    }

    /**
     * Validasi rentang dipakai halaman dan PDF. `rentang()` baru dipanggil setelah
     * format tanggal valid, agar `?mulai=abc` tidak melempar exception Carbon.
     *
     * @return array{rentang: array<string, mixed>, galat: MessageBag}
     */
    private function rentangLaporan(Request $request): array
    {
        $validasi = Validator::make($request->only(['mulai', 'selesai']), [
            'mulai' => ['nullable', 'date_format:Y-m-d'],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ], [
            'mulai.date_format' => 'Tanggal mulai harus berformat YYYY-MM-DD.',
            'selesai.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'selesai.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ]);

        $galat = $validasi->errors();
        $rentang = $this->reportService->rentang(null, null);

        if ($galat->isEmpty()) {
            $rentang = $this->reportService->rentang($request->query('mulai'), $request->query('selesai'));

            foreach ($this->reportService->masalahRentang($rentang) as $kolom => $pesan) {
                $galat->add($kolom === 'start' ? 'mulai' : 'selesai', $pesan);
            }

            if ($galat->isNotEmpty()) {
                $rentang = $this->reportService->rentang(null, null);
            }
        }

        return ['rentang' => $rentang, 'galat' => $galat];
    }

    /**
     * Data bersama halaman dan PDF. PDF tidak memakai `grafik` karena canvas
     * Chart.js tidak bisa dirender dompdf.
     *
     * @param  array<string, mixed>  $rentang
     * @return array<string, mixed>
     */
    private function dataLaporan(array $rentang): array
    {
        $transaksi = $this->reportService->transaksi($rentang);
        $produktivitas = $this->reportService->produktivitas($rentang);
        $rasioNonTunai = $this->reportService->rasioNonTunai($rentang);

        return [
            'transaksi' => $transaksi,
            'produktivitas' => $produktivitas,
            'rasioNonTunai' => $rasioNonTunai,
            'stok' => $this->reportService->stokSparepart($rentang),
            'pembelian' => $this->reportService->pembelian($rentang),
            'kinerja' => $this->reportService->kinerjaMekanik($rentang),
            'harian' => $this->hariBeraktivitas($transaksi, $produktivitas, $rasioNonTunai),
            'rentang' => [
                'mulai' => $rentang['start']->toDateString(),
                'selesai' => $rentang['end']->toDateString(),
                'label' => $rentang['start']->translatedFormat('d M Y')
                    .' sampai '.$rentang['end']->translatedFormat('d M Y'),
            ],
        ];
    }

    /**
     * Render PDF A4 portrait lalu tambahkan nomor halaman. CSS `counter(page)`
     * tidak didukung dompdf, jadi nomor ditulis di kanvas setelah render.
     */
    private function unduhPdf(array $data): Response
    {
        $namaFile = 'laporan-bengkel-'
            .str_replace('-', '', $data['rentang']['mulai'])
            .'-'.str_replace('-', '', $data['rentang']['selesai'])
            .'.pdf';

        $pdf = Pdf::loadView('laporan.pdf', $data)
            ->setPaper('a4', 'portrait')
            ->setOption('defaultFont', 'DejaVu Sans');

        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('helvetica', 'normal');

        $canvas->page_text(
            $canvas->get_width() - 150,
            $canvas->get_height() - 30,
            'Halaman {PAGE_NUM} dari {PAGE_COUNT}',
            $font,
            7,
            [0.35, 0.40, 0.45],
        );

        return $pdf->download($namaFile);
    }

    /**
     * Gabungkan tiga laporan per tanggal dan buang hari tanpa aktivitas,
     * supaya rentang setahun tidak menjadi 366 baris berisi nol.
     *
     * @param  array<string, mixed>  $transaksi
     * @param  array<string, mixed>  $produktivitas
     * @param  array<string, mixed>  $rasioNonTunai
     * @return list<array<string, mixed>>
     */
    private function hariBeraktivitas(array $transaksi, array $produktivitas, array $rasioNonTunai): array
    {
        $kerjaPerTanggal = collect($produktivitas['harian'])->keyBy('tanggal');
        $bayarPerTanggal = collect($rasioNonTunai['harian'])->keyBy('tanggal');

        $harian = array_map(fn (array $baris): array => [
            'tanggal' => $baris['tanggal'],
            'pesanan' => $baris['pesanan'],
            'pengerjaan' => $kerjaPerTanggal[$baris['tanggal']]['pengerjaan'] ?? 0,
            'transaksi' => $bayarPerTanggal[$baris['tanggal']]['transaksi'] ?? 0,
            'pendapatan' => $baris['pendapatan'],
            'rasio_non_tunai' => $bayarPerTanggal[$baris['tanggal']]['rasio_non_tunai'] ?? 0.0,
        ], $transaksi['harian']);

        return array_values(array_filter(
            $harian,
            fn (array $baris): bool => $baris['pesanan'] > 0 || $baris['pengerjaan'] > 0 || $baris['transaksi'] > 0,
        ));
    }
}
