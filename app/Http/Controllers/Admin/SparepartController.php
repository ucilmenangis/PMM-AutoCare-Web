<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sparepart;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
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
            $this->aturan(),
            $this->pesanValidasi(),
        );

        $sparepart = Sparepart::create($data);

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

        if ($totalPemakaian > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Sparepart {$sparepart->nama} sudah dipakai pada {$totalPemakaian} pesanan "
                    .'dan tidak dapat dihapus. Riwayat nota pelanggan harus tetap utuh.',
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

    /**
     * Aturan simpan/ubah. `$sparepart` diisi saat mengubah agar baris itu
     * tidak dianggap bentrok dengan namanya sendiri.
     *
     * @return array<string, array<int, mixed>>
     */
    private function aturan(?Sparepart $sparepart = null): array
    {
        return [
            'nama' => [
                'required', 'string', 'min:3', 'max:100',
                'regex:'.ValidasiNama::POLA,
                ValidasiNama::aturanUnik(Sparepart::class, 'nama', $sparepart?->id_sparepart),
            ],
            'satuan' => ['required', 'string', 'max:20', 'regex:'.ValidasiNama::POLA],
            // Kolomnya decimal(12,2): tanpa batas atas, nilai besar memicu SQLSTATE[22003].
            'harga' => ['required', 'numeric', 'min:'.Sparepart::HARGA_MIN, 'max:'.Sparepart::HARGA_MAKS],
            'stok' => ['required', 'integer', 'min:0', 'max:'.Sparepart::STOK_MAKS],
            'stok_minimal' => ['required', 'integer', 'min:0', 'max:'.Sparepart::STOK_MAKS],
        ];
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
