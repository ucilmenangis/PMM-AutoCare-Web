<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pemasok;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Master pemasok sparepart: bengkel atau toko tempat barang dibeli.
 * Pola sama dengan master Layanan: satu modal, aksi via AJAX + notifikasi.
 */
class PemasokController extends Controller
{
    private const PER_HALAMAN = 15;

    public function index(Request $request): View
    {
        $pencarian = mb_substr(trim((string) $request->query('q')), 0, 100);

        $pemasok = Pemasok::withCount('pembelian')
            ->when($pencarian !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('nama', 'like', "%{$pencarian}%")
                ->orWhere('no_hp', 'like', "%{$pencarian}%")
                ->orWhere('alamat', 'like', "%{$pencarian}%")))
            ->orderBy('nama')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        $semua = Pemasok::query()->get(['aktif']);

        return view('pemasok.index', [
            'pemasok' => $pemasok,
            'pencarian' => $pencarian,
            'ringkasan' => [
                'total' => $semua->count(),
                'aktif' => $semua->where('aktif', true)->count(),
                'nonaktif' => $semua->where('aktif', false)->count(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge($this->rapikanInput($request));
        $data = $request->validate($this->aturan(), $this->pesanValidasi());

        $pemasok = Pemasok::create($data);

        return response()->json([
            'status' => 'success',
            'message' => "Pemasok {$pemasok->nama} berhasil ditambahkan.",
        ]);
    }

    public function update(Request $request, Pemasok $pemasok): JsonResponse
    {
        $request->merge($this->rapikanInput($request));
        $data = $request->validate($this->aturan($pemasok), $this->pesanValidasi());

        $pemasok->update($data);

        return response()->json([
            'status' => 'success',
            'message' => "Data pemasok {$pemasok->nama} berhasil diperbarui.",
        ]);
    }

    public function toggle(Pemasok $pemasok): JsonResponse
    {
        $pemasok->update(['aktif' => ! $pemasok->aktif]);

        return response()->json([
            'status' => 'success',
            'message' => $pemasok->aktif
                ? "Pemasok {$pemasok->nama} diaktifkan."
                : "Pemasok {$pemasok->nama} dinonaktifkan.",
        ]);
    }

    /** Hanya boleh dihapus bila belum punya pembelian, agar nota lama tetap utuh. */
    public function destroy(Pemasok $pemasok): JsonResponse
    {
        if ($pemasok->pembelian()->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pemasok ini sudah dipakai pada pembelian. Nonaktifkan saja supaya riwayatnya tetap utuh.',
            ], 422);
        }

        $nama = $pemasok->nama;
        $pemasok->delete();

        return response()->json([
            'status' => 'success',
            'message' => "Pemasok {$nama} berhasil dihapus.",
        ]);
    }

    /** @return array<string, mixed> */
    private function rapikanInput(Request $request): array
    {
        return [
            'nama' => is_string($request->nama) ? trim($request->nama) : $request->nama,
            'no_hp' => is_string($request->no_hp) ? trim($request->no_hp) : $request->no_hp,
            'alamat' => is_string($request->alamat) ? trim($request->alamat) : $request->alamat,
            'catatan' => is_string($request->catatan) ? trim($request->catatan) : $request->catatan,
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function aturan(?Pemasok $pemasok = null): array
    {
        return [
            'nama' => [
                'required', 'string', 'min:3', 'max:100',
                'regex:'.ValidasiNama::POLA,
                ValidasiNama::aturanUnik(Pemasok::class, 'nama', $pemasok?->id_pemasok),
            ],
            'no_hp' => ['nullable', 'string', ValidasiNama::ATURAN_NO_HP],
            'komisi_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'alamat' => ['nullable', 'string', 'max:255', 'regex:'.ValidasiNama::POLA],
            'catatan' => ['nullable', 'string', 'max:255', 'regex:'.ValidasiNama::POLA],
            'aktif' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    private function pesanValidasi(): array
    {
        return [
            'nama.required' => 'Nama pemasok wajib diisi.',
            'nama.min' => 'Nama pemasok minimal 3 karakter.',
            'nama.max' => 'Nama pemasok maksimal 100 karakter.',
            'nama.regex' => 'Nama pemasok tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
            'no_hp.regex' => 'Nomor HP harus 10 sampai 13 angka.',
            'komisi_persen.numeric' => 'Komisi harus berupa angka.',
            'komisi_persen.min' => 'Komisi tidak boleh negatif.',
            'komisi_persen.max' => 'Komisi maksimal 100 persen.',
            'alamat.max' => 'Alamat maksimal 255 karakter.',
            'alamat.regex' => 'Alamat tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
            'catatan.max' => 'Catatan maksimal 255 karakter.',
            'catatan.regex' => 'Catatan tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
            'aktif.required' => 'Status aktif wajib dipilih.',
            'aktif.boolean' => 'Status aktif tidak valid.',
        ];
    }
}
