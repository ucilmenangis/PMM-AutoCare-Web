<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Pemasok;
use App\Models\Pembelian;
use App\Models\Sparepart;
use App\Services\PembelianService;
use App\Support\ValidasiNama;
use App\Support\WaktuBisnis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pembelian sparepart ke pemasok: stok bertambah saat nota disimpan.
 */
class PembelianController extends Controller
{
    private const PER_HALAMAN = 15;

    public function __construct(private PembelianService $pembelianService) {}

    public function index(Request $request): View
    {
        $mulai = (string) $request->query('mulai', '');
        $selesai = (string) $request->query('selesai', '');
        $idPemasok = (int) $request->query('id_pemasok', 0);
        $status = (string) $request->query('status_bayar', '');

        $pembelian = Pembelian::with(['pemasok', 'pencatat'])
            ->when($mulai !== '', fn ($q) => $q->whereDate('tanggal', '>=', $mulai))
            ->when($selesai !== '', fn ($q) => $q->whereDate('tanggal', '<=', $selesai))
            ->when($idPemasok > 0, fn ($q) => $q->where('id_pemasok', $idPemasok))
            ->when($status === Pembelian::STATUS_UTANG, fn ($q) => $q->where('status_bayar', Pembelian::STATUS_UTANG))
            ->when($status === Pembelian::STATUS_TUNAI, fn ($q) => $q->where('status_bayar', Pembelian::STATUS_TUNAI))
            ->orderByDesc('tanggal')
            ->orderByDesc('id_pembelian')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        return view('pembelian.index', [
            'pembelian' => $pembelian,
            'daftarPemasok' => Pemasok::orderBy('nama')->get(['id_pemasok', 'nama']),
            'filter' => [
                'mulai' => $mulai,
                'selesai' => $selesai,
                'id_pemasok' => $idPemasok,
                'status_bayar' => $status,
            ],
        ]);
    }

    public function create(): View
    {
        return view('pembelian.form', [
            'daftarPemasok' => Pemasok::aktif()->orderBy('nama')->get(['id_pemasok', 'nama']),
            'daftarSparepart' => Sparepart::orderBy('nama')->get(['id_sparepart', 'nama', 'satuan', 'stok', 'harga_beli']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['items' => $this->rapikanItems($request)]);
        $data = $request->validate($this->aturan(), $this->pesanValidasi());

        $duplikat = collect($data['items'])->pluck('id_sparepart')->duplicates();

        if ($duplikat->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Satu sparepart hanya boleh muncul satu kali dalam satu nota.',
            ]);
        }

        $pembelian = $this->pembelianService->catat($data, (int) $request->user()->id_user);

        return redirect()
            ->route('admin.pembelian.show', $pembelian)
            ->with('sukses', "Pembelian {$pembelian->kode_pembelian} disimpan. Stok sudah bertambah.");
    }

    public function show(Pembelian $pembelian): View
    {
        return view('pembelian.detail', [
            'pembelian' => $pembelian->load(['pemasok', 'pencatat', 'detail.sparepart']),
        ]);
    }

    public function destroy(Request $request, Pembelian $pembelian): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'alasan.required' => 'Tulis alasan pembatalan.',
            'alasan.min' => 'Alasan minimal :min karakter.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'alasan.regex' => 'Alasan tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
        ]);

        try {
            $this->pembelianService->batalkan($pembelian, $data['alasan'], (int) $request->user()->id_user);
        } catch (ApiException $e) {
            return back()->with('gagal', $e->getMessage());
        }

        return redirect()
            ->route('admin.pembelian.show', $pembelian)
            ->with('sukses', 'Pembelian dibatalkan dan stok dikembalikan.');
    }

    public function lunas(Pembelian $pembelian): RedirectResponse
    {
        try {
            $this->pembelianService->tandaiLunas($pembelian);
        } catch (ApiException $e) {
            return back()->with('gagal', $e->getMessage());
        }

        return redirect()
            ->route('admin.pembelian.show', $pembelian)
            ->with('sukses', 'Utang pembelian ditandai lunas.');
    }

    /** Sparepart yang stoknya sudah menyentuh batas minimal. */
    public function saran(): View
    {
        $daftar = Sparepart::query()
            ->whereColumn('stok', '<=', 'stok_minimal')
            ->orderBy('stok')
            ->orderBy('nama')
            ->get()
            ->map(fn (Sparepart $item): array => [
                'sparepart' => $item,
                'saran_jumlah' => max(1, $item->stok_minimal * 2 - $item->stok),
            ]);

        return view('pembelian.saran', ['daftar' => $daftar]);
    }

    /** @return array<int, array<string, mixed>> */
    private function rapikanItems(Request $request): array
    {
        $items = $request->input('items');

        if (! is_array($items)) {
            return [];
        }

        return array_map(fn ($item): array => [
            'id_sparepart' => (int) ($item['id_sparepart'] ?? 0),
            'jumlah' => (int) ($item['jumlah'] ?? 0),
            'harga_beli' => (float) ($item['harga_beli'] ?? 0),
        ], $items);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function aturan(): array
    {
        $hariIni = WaktuBisnis::tanggalHariIni();

        return [
            'id_pemasok' => [
                'required', 'integer',
                function (string $atribut, mixed $nilai, \Closure $gagal): void {
                    $ada = Pemasok::whereKey($nilai)->where('aktif', true)->exists();

                    if (! $ada) {
                        $gagal('Pilih pemasok yang masih aktif.');
                    }
                },
            ],
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$hariIni],
            'status_bayar' => ['required', 'in:'.Pembelian::STATUS_TUNAI.','.Pembelian::STATUS_UTANG],
            'jatuh_tempo' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:tanggal', 'required_if:status_bayar,'.Pembelian::STATUS_UTANG],
            'catatan' => ['nullable', 'string', 'max:255', 'regex:'.ValidasiNama::POLA],
            'items' => ['required', 'array', 'min:1', 'max:'.Pembelian::MAKS_BARIS],
            'items.*.id_sparepart' => ['required', 'integer', 'exists:tb_sparepart,id_sparepart'],
            'items.*.jumlah' => ['required', 'integer', 'min:1', 'max:'.Sparepart::STOK_MAKS],
            'items.*.harga_beli' => ['required', 'numeric', 'min:'.Pembelian::HARGA_BELI_MIN, 'max:'.Pembelian::HARGA_BELI_MAKS],
        ];
    }

    /** @return array<string, string> */
    private function pesanValidasi(): array
    {
        return [
            'id_pemasok.required' => 'Pilih pemasok.',
            'id_pemasok.integer' => 'Pemasok tidak valid.',
            'tanggal.required' => 'Tanggal pembelian wajib diisi.',
            'tanggal.date_format' => 'Tanggal pembelian harus berformat YYYY-MM-DD.',
            'tanggal.before_or_equal' => 'Tanggal pembelian tidak boleh di masa depan.',
            'status_bayar.required' => 'Pilih tunai atau utang.',
            'status_bayar.in' => 'Status bayar harus tunai atau utang.',
            'jatuh_tempo.required_if' => 'Utang wajib punya tanggal jatuh tempo.',
            'jatuh_tempo.date_format' => 'Jatuh tempo harus berformat YYYY-MM-DD.',
            'jatuh_tempo.after_or_equal' => 'Jatuh tempo tidak boleh sebelum tanggal pembelian.',
            'items.required' => 'Tambahkan minimal satu item.',
            'items.min' => 'Tambahkan minimal satu item.',
            'items.max' => 'Maksimal :max item per nota.',
            'items.*.id_sparepart.required' => 'Pilih sparepart pada setiap baris.',
            'items.*.id_sparepart.exists' => 'Sparepart pada baris ini tidak ditemukan.',
            'items.*.jumlah.required' => 'Jumlah wajib diisi.',
            'items.*.jumlah.min' => 'Jumlah minimal 1.',
            'items.*.jumlah.max' => 'Jumlah maksimal :max.',
            'items.*.harga_beli.required' => 'Harga beli wajib diisi.',
            'items.*.harga_beli.min' => 'Harga beli minimal Rp :min.',
            'items.*.harga_beli.max' => 'Harga beli maksimal Rp :max.',
        ];
    }
}
