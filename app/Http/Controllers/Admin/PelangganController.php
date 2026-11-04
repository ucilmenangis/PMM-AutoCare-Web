<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\PemindahanMobil;
use App\Models\Pesanan;
use App\Support\ValidasiNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pelanggan & Kendaraan. Akun pelanggan tetap dibuat dari aplikasi; panel ini
 * hanya membantu dua hal yang tidak bisa dilakukan pelanggan sendiri: pindah
 * pemilik mobil bekas dan reset password yang lupa.
 */
class PelangganController extends Controller
{
    private const PER_HALAMAN = 15;

    public function index(Request $request): View
    {
        $pencarian = mb_substr(trim((string) $request->query('q')), 0, 100);

        // Pelanggan terus bertambah: cari nama, HP, email, atau plat, per halaman.
        $pelanggan = Pelanggan::with(['user', 'mobil' => fn ($q) => $q->withCount([
            'pesanan as pesanan_aktif' => fn ($p) => $p->whereIn('status', Pesanan::STATUS_AKTIF),
        ])])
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
            'pilihanPelanggan' => Pelanggan::orderBy('nama')->get(['id_pelanggan', 'nama', 'no_hp']),
        ]);
    }

    /**
     * Pindah pemilik mobil bekas. Hanya data mobil yang pindah; pesanan dan nota
     * lama tetap milik pemilik lama karena menyimpan id_pelanggan sendiri.
     */
    public function pindahMobil(Request $request, Mobil $mobil): JsonResponse
    {
        $request->merge(['alasan' => ValidasiNama::rapikan($request->input('alasan'))]);

        $data = $request->validate([
            'id_pelanggan_baru' => ['required', 'integer', 'exists:tb_pelanggan,id_pelanggan'],
            'alasan' => ['required', 'string', 'min:5', 'max:255', 'regex:'.ValidasiNama::POLA],
        ], [
            'id_pelanggan_baru.required' => 'Pilih pemilik baru.',
            'id_pelanggan_baru.exists' => 'Pemilik baru tidak ditemukan.',
            'alasan.required' => 'Alasan wajib diisi, misalnya "Dijual, STNK sudah dicek".',
            'alasan.min' => 'Alasan minimal :min karakter.',
            'alasan.max' => 'Alasan maksimal :max karakter.',
            'alasan.regex' => 'Alasan hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar.',
        ]);

        $jejak = DB::transaction(function () use ($request, $mobil, $data) {
            $segar = Mobil::whereKey($mobil->id_mobil)->lockForUpdate()->firstOrFail();

            if ((int) $data['id_pelanggan_baru'] === $segar->id_pelanggan) {
                throw ValidationException::withMessages([
                    'id_pelanggan_baru' => 'Mobil ini sudah milik pelanggan tersebut.',
                ]);
            }

            $kodeAktif = $segar->pesanan()->whereIn('status', Pesanan::STATUS_AKTIF)->value('kode_pesanan');
            if ($kodeAktif !== null) {
                throw ValidationException::withMessages([
                    'id_pelanggan_baru' => "Mobil {$segar->plat_nomor} masih punya pesanan aktif ({$kodeAktif}). Selesaikan atau batalkan pesanan itu dulu.",
                ]);
            }

            $jejak = PemindahanMobil::create([
                'id_mobil' => $segar->id_mobil,
                'id_pelanggan_lama' => $segar->id_pelanggan,
                'id_pelanggan_baru' => (int) $data['id_pelanggan_baru'],
                'alasan' => $data['alasan'],
                'dipindah_oleh' => $request->user()->id_user,
            ]);
            $segar->update(['id_pelanggan' => $jejak->id_pelanggan_baru]);

            return $jejak;
        });

        $baru = $jejak->pelangganBaru->nama;

        return response()->json([
            'status' => 'success',
            'message' => "Mobil {$mobil->plat_nomor} sekarang milik {$baru}. Riwayat servis lama tetap milik pemilik lama.",
        ]);
    }

    /**
     * Reset password pelanggan yang lupa. Reset lewat email butuh layanan
     * pengirim, jadi admin memberi password sementara secara langsung dan
     * semua sesi lama dicabut.
     */
    public function resetPassword(Pelanggan $pelanggan): JsonResponse
    {
        $sementara = Str::password(10, symbols: false);
        $user = $pelanggan->user;

        DB::transaction(function () use ($user, $sementara) {
            $user->update(['password' => Hash::make($sementara)]);
            $user->tokens()->delete();
        });

        return response()->json([
            'status' => 'success',
            'message' => "Password sementara untuk {$pelanggan->nama} dibuat. Sampaikan langsung ke pelanggan, lalu minta ganti lewat Profil.",
            'password_sementara' => $sementara,
        ]);
    }
}
