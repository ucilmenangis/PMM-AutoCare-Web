<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mekanik;
use App\Models\Pesanan;
use Illuminate\View\View;

/**
 * Data mekanik bengkel. Mekanik tidak punya akun login — seluruh datanya
 * dikelola admin, dan progresnya dicatat atas nama admin.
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
        ]);
    }
}
