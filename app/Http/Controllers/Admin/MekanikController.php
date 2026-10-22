<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mekanik;
use App\Models\Pesanan;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Master data mekanik bengkel. Mekanik tidak punya akun login,
 * sehingga seluruh data dan progresnya dicatat oleh admin.
 */
class MekanikController extends Controller
{
    public function index(): View
    {
        $mekanik = Mekanik::withCount([
            'pengerjaan as tugas_berjalan' => function ($query) {
                $query->whereHas('pesanan', function ($q) {
                    $q->whereIn('status', [Pesanan::STATUS_DITERIMA, Pesanan::STATUS_DIKERJAKAN]);
                });
            },
            'pengerjaan as total_penugasan',
        ])
            ->orderBy('nama')
            ->get();

        return view('mekanik.index', [
            'mekanik' => $mekanik,
            'ringkasan' => [
                'total_mekanik' => $mekanik->count(),
                'aktif' => $mekanik->where('aktif', true)->count(),
                'bertugas' => $mekanik->where('tugas_berjalan', '>', 0)->count(),
            ],
            'saranSpesialis' => $this->saranSpesialis(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge($this->rapikanInput($request));

        $data = $request->validate(
            [
                'nama' => ['required', 'string', 'min:4', 'max:40', 'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u', ValidasiNama::aturanUnik(Mekanik::class)],
                'spesialis' => ['required', 'string', 'min:3', 'max:20', 'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u'],
                'no_hp' => ['required', ValidasiNama::ATURAN_NO_HP],
            ],
            $this->pesanValidasi(),
        );

        $mekanik = Mekanik::create([...$data, 'aktif' => true]);

        return response()->json([
            'status' => 'success',
            'message' => "Mekanik {$mekanik->nama} berhasil ditambahkan.",
        ]);
    }

    public function update(Request $request, Mekanik $mekanik): JsonResponse
    {
        $request->merge([...$this->rapikanInput($request), 'aktif' => $request->boolean('aktif')]);

        $data = $request->validate(
            [
                'nama' => ['required', 'string', 'min:4', 'max:40', 'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u', ValidasiNama::aturanUnik(Mekanik::class, 'nama', $mekanik->id_mekanik)],
                'spesialis' => ['required', 'string', 'min:3', 'max:20', 'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u'],
                'no_hp' => ['required', ValidasiNama::ATURAN_NO_HP],
                'aktif' => ['required', 'boolean'],
            ],
            $this->pesanValidasi(),
        );

        if ($mekanik->aktif && ! $data['aktif'] && ($tolak = $this->tolakNonaktifSaatBertugas($mekanik))) {
            return $tolak;
        }

        $mekanik->update($data);

        return response()->json([
            'status' => 'success',
            'message' => "Data mekanik {$mekanik->nama} berhasil diperbarui.",
        ]);
    }

    /** Aktifkan/nonaktifkan mekanik tanpa menghapus riwayat pengerjaannya. */
    public function toggle(Mekanik $mekanik): JsonResponse
    {
        if ($mekanik->aktif && ($tolak = $this->tolakNonaktifSaatBertugas($mekanik))) {
            return $tolak;
        }

        $mekanik->update(['aktif' => ! $mekanik->aktif]);

        $label = $mekanik->aktif ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json([
            'status' => 'success',
            'message' => "Mekanik {$mekanik->nama} berhasil {$label}.",
        ]);
    }

    /** Soft delete agar nama mekanik tetap terbaca pada nota pelanggan lama. */
    public function destroy(Mekanik $mekanik): JsonResponse
    {
        $tugasBerjalan = $mekanik->jumlahTugasBerjalan();

        if ($tugasBerjalan > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Mekanik {$mekanik->nama} sedang mengerjakan {$tugasBerjalan} pesanan. "
                    .'Selesaikan atau alihkan tugasnya terlebih dahulu sebelum dihapus.',
            ], 422);
        }

        $nama = $mekanik->nama;
        $totalPenugasan = $mekanik->pengerjaan()->count();

        $mekanik->delete();

        $pesan = $totalPenugasan > 0
            ? "Mekanik {$nama} berhasil dihapus. {$totalPenugasan} riwayat pengerjaannya tetap tersimpan."
            : "Mekanik {$nama} berhasil dihapus.";

        return response()->json(['status' => 'success', 'message' => $pesan]);
    }

    /** Buang spasi tepi nama & spesialis, tanpa memaksa kapitalisasi. */
    private function rapikanInput(Request $request): array
    {
        return [
            'nama' => is_string($request->nama) ? trim($request->nama) : $request->nama,
            'spesialis' => is_string($request->spesialis) ? trim($request->spesialis) : $request->spesialis,
        ];
    }

    /** @return array<string, string> */
    private function pesanValidasi(): array
    {
        return [
            'nama.required' => 'Field nama harus diisi!',
            'nama.min' => 'Nama mekanik minimal 4 karakter!',
            'nama.max' => 'Nama mekanik maksimal 40 karakter!',
            'nama.regex' => 'Nama mekanik harus mengandung huruf dan tidak boleh memakai simbol seperti #, $, %, @, atau { }.',
            'spesialis.required' => 'Field spesialis harus diisi!',
            'spesialis.min' => 'Spesialis minimal 3 karakter!',
            'spesialis.max' => 'Spesialis maksimal 20 karakter!',
            'spesialis.regex' => 'Spesialis harus mengandung huruf dan tidak boleh memakai simbol seperti #, $, %, @, atau { }.',
            'no_hp.required' => 'Field nomor hp mekanik harus diisi!',
            'no_hp.digits_between' => 'Nomor HP harus berupa angka 10–13 digit!',
        ];
    }

    /** Tolak penonaktifan selama mekanik masih memegang pesanan aktif. */
    private function tolakNonaktifSaatBertugas(Mekanik $mekanik): ?JsonResponse
    {
        $tugasBerjalan = $mekanik->jumlahTugasBerjalan();

        if ($tugasBerjalan === 0) {
            return null;
        }

        return response()->json([
            'status' => 'error',
            'message' => "Mekanik {$mekanik->nama} masih mengerjakan {$tugasBerjalan} pesanan dan tidak dapat dinonaktifkan. "
                .'Selesaikan tugasnya terlebih dahulu.',
        ], 422);
    }

    /**
     * Bidang keahlian yang pernah dipakai, untuk saran input.
     *
     * @return Collection<int, string>
     */
    private function saranSpesialis(): Collection
    {
        return Mekanik::withTrashed()
            ->select('spesialis')
            ->distinct()
            ->orderBy('spesialis')
            ->pluck('spesialis')
            ->filter()
            ->values();
    }
}
