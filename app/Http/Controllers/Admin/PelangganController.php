<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pelanggan;
use App\Rules\MaxPasswordBytes;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Kelola informasi akun pelanggan: lihat, ubah, dan hapus. Akun hanya dibuat
 * pelanggan sendiri dari aplikasi, dan mobil hanya ditampilkan. Pelanggan yang
 * lupa password menghubungi admin, lalu admin mengisi password baru di form Ubah.
 */
class PelangganController extends Controller
{
    private const PER_HALAMAN = 15;

    public function bukaBlokir(Pelanggan $pelanggan): JsonResponse
    {
        $pelanggan->pesanan()->whereNotNull('tidak_datang_at')->whereNull('dimaafkan_at')
            ->where('tidak_datang_at', '>=', now()->subDays(60))
            ->update(['dimaafkan_at' => now()]);

        return response()->json(['status' => 'success', 'message' => 'Blokir booking dibuka.']);
    }

    public function index(Request $request): View
    {
        $pencarian = mb_substr(trim((string) $request->query('q')), 0, 100);

        // Pelanggan terus bertambah: cari nama, HP, email, atau plat, per halaman.
        $pelanggan = Pelanggan::with(['user', 'mobil'])
            ->withCount('pesanan')
            ->when($pencarian !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('nama', 'like', "%{$pencarian}%")
                ->orWhere('no_hp', 'like', "%{$pencarian}%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$pencarian}%"))
                ->orWhereHas('mobil', fn ($m) => $m->where('plat_nomor', 'like', "%{$pencarian}%"))))
            ->orderBy('nama')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        return view('pelanggan.index', [
            'pelanggan' => $pelanggan,
            'pencarian' => $pencarian,
        ]);
    }

    /**
     * Nama dan no HP disimpan di tb_user dan tb_pelanggan, jadi keduanya diubah bersama.
     * Password baru opsional; bila diisi, semua sesi aplikasi lama dicabut.
     */
    public function update(Request $request, Pelanggan $pelanggan): JsonResponse
    {
        $request->merge([
            'nama' => ValidasiNama::rapikan($request->input('nama')),
            'email' => is_string($request->email) ? mb_strtolower(trim($request->email)) : $request->email,
            'no_hp' => is_string($request->no_hp) ? preg_replace('/[\s-]+/', '', $request->no_hp) : $request->no_hp,
            'alamat' => ValidasiNama::rapikan($request->input('alamat')),
        ]);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100', 'regex:'.ValidasiNama::POLA, 'regex:/\p{L}/u'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('tb_user', 'email')->ignore($pelanggan->id_user, 'id_user')],
            'no_hp' => ['required', ValidasiNama::ATURAN_NO_HP],
            'alamat' => ['nullable', 'string', 'max:500', 'regex:'.ValidasiNama::POLA],
            'password' => ['nullable', 'string', Password::min(8), new MaxPasswordBytes],
        ], [
            'nama.regex' => 'Nama harus mengandung huruf dan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'email.unique' => 'Email ini sudah dipakai akun lain.',
            'alamat.regex' => 'Alamat hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
            'password.min' => 'Password baru minimal :min karakter.',
        ]);

        $gantiPassword = filled($data['password'] ?? null);

        DB::transaction(function () use ($pelanggan, $data, $gantiPassword) {
            $user = $pelanggan->user;
            $user->fill([
                'name' => $data['nama'],
                'email' => $data['email'],
                'no_hp' => $data['no_hp'],
            ]);
            if ($gantiPassword) {
                $user->password = $data['password'];
                $user->tokens()->delete();
            }
            $user->save();
            $pelanggan->update([
                'nama' => $data['nama'],
                'no_hp' => $data['no_hp'],
                'alamat' => $data['alamat'] ?? null,
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => $gantiPassword
                ? "Data akun {$data['nama']} diperbarui. Password baru berlaku, sampaikan langsung ke pelanggan."
                : "Data akun {$data['nama']} diperbarui.",
        ]);
    }

    /** Hanya akun tanpa riwayat pesanan, supaya riwayat servis dan nota tidak hilang. */
    public function destroy(Pelanggan $pelanggan): JsonResponse
    {
        $jumlahPesanan = $pelanggan->pesanan()->count();

        if ($jumlahPesanan > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "{$pelanggan->nama} sudah punya {$jumlahPesanan} riwayat pesanan, jadi akunnya tidak bisa dihapus. "
                    .'Riwayat servis dan nota tetap harus tersimpan.',
            ], 422);
        }

        // Menghapus user ikut menghapus pelanggan dan mobilnya (cascade); sesi aplikasi dicabut dulu.
        DB::transaction(function () use ($pelanggan) {
            $pelanggan->user->tokens()->delete();
            $pelanggan->user->delete();
        });

        return response()->json([
            'status' => 'success',
            'message' => "Akun {$pelanggan->nama} dihapus.",
        ]);
    }
}
