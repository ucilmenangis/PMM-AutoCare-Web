<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GerakanStok;
use App\Models\PembelianDetail;
use App\Models\Sparepart;
use App\Services\SparepartService;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Master data sparepart: harga & persediaan.
 * Pemakaian pada pesanan dicatat di PesananController (stok berkurang di sana).
 */
class SparepartController extends Controller
{
    private const PER_HALAMAN = 15;

    public function index(Request $request): View
    {
        $pencarian = mb_substr(trim((string) $request->query('q')), 0, 100);

        // Data bisa ratusan: cari nama/satuan dan tampil per halaman.
        $sparepart = Sparepart::withCount('detailSparepart as total_pemakaian')
            ->when($pencarian !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('nama', 'like', "%{$pencarian}%")
                ->orWhere('satuan', 'like', "%{$pencarian}%")))
            ->orderBy('nama')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        // Ringkasan selalu dari seluruh persediaan, tidak ikut pencarian.
        $semua = Sparepart::query()->get(['harga', 'stok', 'stok_minimal']);

        return view('sparepart.index', [
            'sparepart' => $sparepart,
            'pencarian' => $pencarian,
            'ringkasan' => [
                'total_item' => $semua->count(),
                'nilai_modal' => (float) $semua->sum(fn (Sparepart $s) => (float) $s->harga_beli * $s->stok),
                'nilai_persediaan' => (float) $semua->sum(fn (Sparepart $s) => (float) $s->harga * $s->stok),
                'stok_menipis' => $semua->filter(fn (Sparepart $s) => $s->stok > 0 && $s->stok <= $s->stok_minimal)->count(),
                'stok_habis' => $semua->where('stok', 0)->count(),
            ],
            'saranSatuan' => $this->saranSatuan(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge($this->rapikanInput($request));

        $data = $request->validate(
            $this->aturan(null, true),
            $this->pesanValidasi(),
        );

        $sparepart = Sparepart::create($data);

        if ((int) $sparepart->stok > 0) {
            GerakanStok::create([
                'id_sparepart' => $sparepart->id_sparepart,
                'jenis' => GerakanStok::JENIS_MASUK,
                'jumlah' => (int) $sparepart->stok,
                'stok_sebelum' => 0,
                'stok_sesudah' => (int) $sparepart->stok,
                'sumber' => GerakanStok::SUMBER_KOREKSI,
                'id_sumber' => null,
                'keterangan' => 'Stok awal saat sparepart dibuat',
                'dicatat_oleh' => auth()->id(),
                'waktu' => now(),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => "Sparepart {$sparepart->nama} berhasil ditambahkan.",
        ]);
    }

    public function update(Request $request, Sparepart $sparepart): JsonResponse
    {
        $request->merge($this->rapikanInput($request));

        $data = $request->validate(
            $this->aturan($sparepart),
            $this->pesanValidasi(),
        );

        $sparepart->update($data);

        return response()->json([
            'status' => 'success',
            'message' => "Data sparepart {$sparepart->nama} berhasil diperbarui.",
        ]);
    }

    /** Hanya boleh dihapus bila belum pernah dipakai, agar nota lama tetap utuh. */
    public function destroy(Sparepart $sparepart): JsonResponse
    {
        $totalPemakaian = $sparepart->detailSparepart()->count();
        $totalPembelian = PembelianDetail::where('id_sparepart', $sparepart->id_sparepart)->count();

        if ($totalPemakaian > 0 || $totalPembelian > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Sparepart {$sparepart->nama} sudah punya riwayat pesanan atau pembelian "
                    .'dan tidak dapat dihapus. Riwayatnya harus tetap utuh.',
            ], 422);
        }

        $nama = $sparepart->nama;
        $sparepart->delete();

        return response()->json([
            'status' => 'success',
            'message' => "Sparepart {$nama} berhasil dihapus.",
        ]);
    }

    /** Buang spasi tepi nama & satuan sebelum divalidasi. */
    private function rapikanInput(Request $request): array
    {
        return [
            'nama' => is_string($request->nama) ? trim($request->nama) : $request->nama,
            'satuan' => is_string($request->satuan) ? trim($request->satuan) : $request->satuan,
        ];
    }

    /** Kartu stok: riwayat masuk, keluar, dan koreksi untuk satu sparepart. */
    public function kartuStok(Sparepart $sparepart): View
    {
        $gerakan = $sparepart->gerakanStok()
            ->with('pencatat')
            ->orderByDesc('waktu')
            ->orderByDesc('id_gerakan')
            ->paginate(15);

        return view('sparepart.kartu-stok', [
            'sparepart' => $sparepart,
            'gerakan' => $gerakan,
        ]);
    }

    /** Koreksi stok manual wajib beralasan dan tercatat di kartu stok. */
    public function koreksiStok(Request $request, Sparepart $sparepart, SparepartService $sparepartService): RedirectResponse
    {
        $data = $request->validate([
            'stok' => ['required', 'integer', 'min:0', 'max:'.Sparepart::STOK_MAKS],
            'alasan' => ['required', 'string', 'min:10', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'stok.required' => 'Stok baru wajib diisi.',
            'stok.integer' => 'Stok harus berupa angka bulat.',
            'stok.min' => 'Stok tidak boleh negatif.',
            'stok.max' => 'Stok maksimal :max.',
            'alasan.required' => 'Tulis alasan koreksi stok.',
            'alasan.min' => 'Alasan minimal :min karakter.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'alasan.regex' => 'Alasan tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
        ]);

        $sparepartService->koreksiStok($sparepart, (int) $data['stok'], $data['alasan'], (int) $request->user()->id_user);

        return back()->with('sukses', "Stok {$sparepart->nama} dikoreksi menjadi {$data['stok']}.");
    }

    /**
     * Aturan simpan/ubah. `$sparepart` diisi saat mengubah agar baris itu
     * tidak dianggap bentrok dengan namanya sendiri. `stok` hanya divalidasi
     * saat membuat barang baru; perubahan stok setelahnya lewat pembelian/koreksi.
     *
     * @return array<string, array<int, mixed>>
     */
    private function aturan(?Sparepart $sparepart = null, bool $denganStok = false): array
    {
        $aturan = [
            'nama' => [
                'required', 'string', 'min:3', 'max:100',
                'regex:'.ValidasiNama::POLA,
                ValidasiNama::aturanUnik(Sparepart::class, 'nama', $sparepart?->id_sparepart),
            ],
            'satuan' => ['required', 'string', 'max:20', 'regex:'.ValidasiNama::POLA],
            // Kolomnya decimal(12,2): tanpa batas atas, nilai besar memicu SQLSTATE[22003].
            'harga' => ['required', 'numeric', 'min:'.Sparepart::HARGA_MIN, 'max:'.Sparepart::HARGA_MAKS],
            'stok_minimal' => ['required', 'integer', 'min:0', 'max:'.Sparepart::STOK_MAKS],
        ];

        if ($denganStok) {
            $aturan['stok'] = ['required', 'integer', 'min:0', 'max:'.Sparepart::STOK_MAKS];
        }

        return $aturan;
    }

    /** @return array<string, string> */
    private function pesanValidasi(): array
    {
        return [
            'nama.required' => 'Nama sparepart wajib diisi.',
            'nama.min' => 'Nama sparepart minimal 3 karakter.',
            'nama.max' => 'Nama sparepart maksimal 100 karakter.',
            'nama.regex' => 'Nama sparepart tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
            'satuan.required' => 'Satuan wajib diisi.',
            'satuan.regex' => 'Satuan tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
            'harga.required' => 'Harga wajib diisi.',
            'harga.numeric' => 'Harga harus berupa angka.',
            'harga.min' => 'Harga sparepart harus lebih dari Rp0.',
            'harga.max' => 'Harga maksimal Rp :max.',
            'stok.required' => 'Stok wajib diisi.',
            'stok.integer' => 'Stok harus berupa angka bulat.',
            'stok.min' => 'Stok tidak boleh negatif.',
            'stok.max' => 'Stok maksimal :max.',
            'stok_minimal.required' => 'Stok minimal wajib diisi.',
            'stok_minimal.integer' => 'Stok minimal harus berupa angka bulat.',
            'stok_minimal.min' => 'Stok minimal tidak boleh negatif.',
            'stok_minimal.max' => 'Stok minimal maksimal :max.',
        ];
    }

    /**
     * Satuan yang pernah dipakai, untuk saran input.
     *
     * @return Collection<int, string>
     */
    private function saranSatuan(): Collection
    {
        return Sparepart::select('satuan')
            ->distinct()
            ->orderBy('satuan')
            ->pluck('satuan')
            ->filter()
            ->values();
    }
}
