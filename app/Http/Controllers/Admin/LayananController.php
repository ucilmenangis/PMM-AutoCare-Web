<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JenisLayanan;
use App\Models\MekanikKeahlian;
use App\Services\DeadlineService;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master data layanan: nama, kategori, harga jasa, dan estimasi pengerjaan.
 * Pesanan menyimpan salinan harga, jadi perubahan harga tidak mengubah tagihan lama.
 */
class LayananController extends Controller
{
    private const PER_HALAMAN = 15;

    public const HARGA_MIN = 1000;

    public const HARGA_MAKS = 50000000;

    public const ESTIMASI_MIN = 15;

    public function index(Request $request): View
    {
        $pencarian = mb_substr(trim((string) $request->query('q')), 0, 100);

        // Daftar bisa bertambah lewat menu ini: cari nama/kategori dan tampil per halaman.
        $layanan = JenisLayanan::withCount('detailLayanan as total_pemakaian')
            ->when($pencarian !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('nama_layanan', 'like', "%{$pencarian}%")
                ->orWhere('kategori', 'like', "%{$pencarian}%")))
            ->orderBy('nama_layanan')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        // Ringkasan selalu dari seluruh layanan, tidak ikut pencarian.
        $semua = JenisLayanan::query()->get(['aktif']);

        return view('layanan.index', [
            'layanan' => $layanan,
            'pencarian' => $pencarian,
            'ringkasan' => [
                'total' => $semua->count(),
                'aktif' => $semua->where('aktif', true)->count(),
                'nonaktif' => $semua->where('aktif', false)->count(),
            ],
            'pilihanKategori' => $this->pilihanKategori(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge($this->rapikanInput($request));
        $data = $request->validate($this->aturan(), $this->pesanValidasi());

        $layanan = JenisLayanan::create($data);

        return response()->json([
            'status' => 'success',
            'message' => "Layanan {$layanan->nama_layanan} berhasil ditambahkan.",
        ]);
    }

    public function update(Request $request, JenisLayanan $layanan): JsonResponse
    {
        $request->merge($this->rapikanInput($request));
        $data = $request->validate($this->aturan($layanan), $this->pesanValidasi());

        $layanan->update($data);

        return response()->json([
            'status' => 'success',
            'message' => "Layanan {$layanan->nama_layanan} berhasil diperbarui. Pesanan yang sudah ada tetap memakai harga lama.",
        ]);
    }

    /** Hanya boleh dihapus bila belum pernah dipesan, agar nota lama tetap utuh. */
    public function destroy(JenisLayanan $layanan): JsonResponse
    {
        $totalPemakaian = $layanan->detailLayanan()->count();

        if ($totalPemakaian > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Layanan {$layanan->nama_layanan} sudah dipakai di {$totalPemakaian} pesanan dan tidak dapat dihapus. "
                    .'Nonaktifkan saja supaya tidak bisa dipesan lagi, riwayatnya tetap utuh.',
            ], 422);
        }

        $nama = $layanan->nama_layanan;
        $layanan->delete();

        return response()->json([
            'status' => 'success',
            'message' => "Layanan {$nama} berhasil dihapus.",
        ]);
    }

    /** Nonaktif berarti tidak bisa dipilih untuk pesanan baru; pesanan lama tidak berubah. */
    public function toggle(JenisLayanan $layanan): JsonResponse
    {
        $layanan->update(['aktif' => ! $layanan->aktif]);

        return response()->json([
            'status' => 'success',
            'message' => $layanan->aktif
                ? "Layanan {$layanan->nama_layanan} aktif dan bisa dipesan lagi."
                : "Layanan {$layanan->nama_layanan} nonaktif dan tidak bisa dipilih untuk pesanan baru.",
        ]);
    }

    /** @return array<string, mixed> */
    private function rapikanInput(Request $request): array
    {
        $kategori = $request->input('kategori');

        return [
            'nama_layanan' => ValidasiNama::rapikan($request->input('nama_layanan')),
            'kategori' => is_string($kategori) ? mb_strtolower(trim($kategori)) : $kategori,
            'aktif' => $request->boolean('aktif'),
        ];
    }

    /**
     * Aturan simpan/ubah. `$layanan` diisi saat mengubah agar baris itu
     * tidak dianggap bentrok dengan namanya sendiri.
     *
     * @return array<string, array<int, mixed>>
     */
    private function aturan(?JenisLayanan $layanan = null): array
    {
        return [
            'nama_layanan' => [
                'required', 'string', 'min:3', 'max:100',
                'regex:'.ValidasiNama::POLA,
                ValidasiNama::aturanUnik(JenisLayanan::class, 'nama_layanan', $layanan?->id_layanan),
            ],
            'kategori' => ['required', 'string', Rule::in($this->pilihanKategori()->all())],
            'harga_jasa' => ['required', 'integer', 'min:'.self::HARGA_MIN, 'max:'.self::HARGA_MAKS],
            'estimasi_menit' => ['required', 'integer', 'min:'.self::ESTIMASI_MIN, 'max:'.DeadlineService::DURASI_MAKS],
            'aktif' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    private function pesanValidasi(): array
    {
        return [
            'nama_layanan.required' => 'Nama layanan wajib diisi.',
            'nama_layanan.min' => 'Nama layanan minimal :min karakter.',
            'nama_layanan.max' => 'Nama layanan maksimal :max karakter.',
            'nama_layanan.regex' => 'Nama layanan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'kategori.required' => 'Kategori wajib dipilih.',
            'kategori.in' => 'Kategori tidak dikenal. Pilih dari daftar.',
            'harga_jasa.required' => 'Harga jasa wajib diisi.',
            'harga_jasa.integer' => 'Harga jasa harus angka bulat dalam rupiah.',
            'harga_jasa.min' => 'Harga jasa minimal Rp '.number_format(self::HARGA_MIN, 0, ',', '.').'.',
            'harga_jasa.max' => 'Harga jasa maksimal Rp '.number_format(self::HARGA_MAKS, 0, ',', '.').'.',
            'estimasi_menit.required' => 'Estimasi pengerjaan wajib diisi.',
            'estimasi_menit.integer' => 'Estimasi pengerjaan harus angka bulat dalam menit.',
            'estimasi_menit.min' => 'Estimasi pengerjaan minimal :min menit.',
            'estimasi_menit.max' => 'Estimasi pengerjaan maksimal :max menit (2 hari).',
        ];
    }

    /**
     * Kategori menentukan tanda "Cocok" dengan keahlian mekanik, jadi pilihannya
     * perawatan rutin, keahlian mekanik, dan kategori yang sudah dipakai layanan.
     *
     * @return Collection<int, string>
     */
    private function pilihanKategori(): Collection
    {
        return collect(['perawatan rutin'])
            ->merge(MekanikKeahlian::kosakata())
            ->merge(JenisLayanan::query()->distinct()->pluck('kategori'))
            ->filter()
            ->map(fn (string $k): string => mb_strtolower(trim($k)))
            ->unique()
            ->sort()
            ->values();
    }
}
