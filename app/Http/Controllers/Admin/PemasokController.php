<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pemasok;
use App\Support\ValidasiNama;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Master pemasok sparepart: bengkel atau toko tempat barang dibeli.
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
                ->orWhere('no_hp', 'like', "%{$pencarian}%")))
            ->orderBy('nama')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        return view('pemasok.index', [
            'pemasok' => $pemasok,
            'pencarian' => $pencarian,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge($this->rapikanInput($request));
        $data = $request->validate($this->aturan(), $this->pesanValidasi());

        $pemasok = Pemasok::create($data);

        return back()->with('sukses', "Pemasok {$pemasok->nama} berhasil ditambahkan.");
    }

    public function update(Request $request, Pemasok $pemasok): RedirectResponse
    {
        $request->merge($this->rapikanInput($request));
        $data = $request->validate($this->aturan($pemasok), $this->pesanValidasi());

        $pemasok->update($data);

        return back()->with('sukses', "Data pemasok {$pemasok->nama} berhasil diperbarui.");
    }

    public function toggle(Pemasok $pemasok): RedirectResponse
    {
        $pemasok->update(['aktif' => ! $pemasok->aktif]);

        return back()->with(
            'sukses',
            $pemasok->aktif
                ? "Pemasok {$pemasok->nama} diaktifkan."
                : "Pemasok {$pemasok->nama} dinonaktifkan.",
        );
    }

    /** Hanya boleh dihapus bila belum punya pembelian, agar nota lama tetap utuh. */
    public function destroy(Pemasok $pemasok): RedirectResponse
    {
        if ($pemasok->pembelian()->exists()) {
            return back()->with(
                'gagal',
                'Pemasok ini sudah dipakai pada pembelian. Nonaktifkan saja supaya riwayatnya tetap utuh.',
            );
        }

        $nama = $pemasok->nama;
        $pemasok->delete();

        return back()->with('sukses', "Pemasok {$nama} berhasil dihapus.");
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
            'alamat' => ['nullable', 'string', 'max:255', 'regex:'.ValidasiNama::POLA],
            'catatan' => ['nullable', 'string', 'max:255', 'regex:'.ValidasiNama::POLA],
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
            'alamat.max' => 'Alamat maksimal 255 karakter.',
            'alamat.regex' => 'Alamat tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
            'catatan.max' => 'Catatan maksimal 255 karakter.',
            'catatan.regex' => 'Catatan tidak boleh mengandung simbol seperti #, $, %, @, atau { }.',
        ];
    }
}
