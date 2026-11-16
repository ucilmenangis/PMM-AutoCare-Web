<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\View\View;

/**
 * Halaman laporan owner untuk panel web. Hanya membaca data; pemilik
 * bengkel boleh membuka, tetapi tidak ada aksi ubah di sini.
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
        $validasi = Validator::make($request->only(['mulai', 'selesai']), [
            'mulai' => ['nullable', 'date_format:Y-m-d'],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ], [
            'mulai.date_format' => 'Tanggal mulai harus berformat YYYY-MM-DD.',
            'selesai.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'selesai.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ]);
        $galat = $validasi->errors();

        $rentang = $this->reportService->rentang($request->query('mulai'), $request->query('selesai'));

        if ($galat->isEmpty()) {
            foreach ($this->reportService->masalahRentang($rentang) as $kolom => $pesan) {
                $galat->add($kolom === 'start' ? 'mulai' : 'selesai', $pesan);
            }
        }

        if ($galat->isNotEmpty()) {
            $rentang = $this->reportService->rentang(null, null);
        }

        $transaksi = $this->reportService->transaksi($rentang);
        $produktivitas = $this->reportService->produktivitas($rentang);
        $rasioNonTunai = $this->reportService->rasioNonTunai($rentang);

        return view('laporan.index', [
            'transaksi' => $transaksi,
            'produktivitas' => $produktivitas,
            'rasioNonTunai' => $rasioNonTunai,
            'grafik' => $this->reportService->grafik($rentang, $transaksi),
            'harian' => $this->hariBeraktivitas($transaksi, $produktivitas, $rasioNonTunai),
            'rentang' => [
                'mulai' => $rentang['start']->toDateString(),
                'selesai' => $rentang['end']->toDateString(),
                'label' => $rentang['start']->translatedFormat('d M Y')
                    .' sampai '.$rentang['end']->translatedFormat('d M Y'),
            ],
        ])->withErrors(new MessageBag($galat->messages()));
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
