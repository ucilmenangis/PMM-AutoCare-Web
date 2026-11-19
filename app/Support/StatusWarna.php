<?php

namespace App\Support;

use App\Models\Pesanan;

/**
 * Satu sumber label dan palet status pesanan: badge di tabel dan detail, titik
 * legend filter, kelas chip autocomplete, dan warna keterangan pelacak.
 * Menambah status baru (misalnya `siap_dicek`) cukup mengubah peta di bawah.
 */
class StatusWarna
{
    /**
     * Peta status => [label, kelas badge, kelas titik].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const PETA = [
        'menunggu' => ['Menunggu', 'bg-amber-50 text-amber-800 border-amber-200', 'bg-[#E5A919]'],
        'diterima' => ['Diterima', 'bg-blue-50 text-blue-700 border-blue-200', 'bg-blue-500'],
        'dikerjakan' => ['Dikerjakan', 'bg-indigo-50 text-indigo-700 border-indigo-200', 'bg-indigo-500'],
        'siap_dicek' => ['Siap Dicek', 'bg-cyan-50 text-cyan-700 border-cyan-200', 'bg-cyan-500'],
        'selesai' => ['Selesai', 'bg-emerald-50 text-emerald-700 border-emerald-200', 'bg-emerald-500'],
        'ditolak' => ['Ditolak', 'bg-rose-50 text-rose-700 border-rose-200', 'bg-rose-500'],
        'dibatalkan' => ['Dibatalkan', 'bg-slate-100 text-slate-600 border-slate-200', 'bg-slate-400'],
    ];

    /** Dipakai saat status belum terdaftar di PETA. */
    private const BAKU_BADGE = 'bg-slate-100 text-slate-600 border-slate-200';

    private const BAKU_TITIK = 'bg-slate-400';

    /** Nada keterangan PelacakPesanan, bukan status pesanan. */
    private const NADA = [
        'menunggu' => 'bg-amber-50 text-amber-800 border-amber-200',
        'berhasil' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'gagal' => 'bg-rose-50 text-rose-700 border-rose-200',
        'proses' => 'bg-blue-50 text-blue-700 border-blue-200',
        'catatan' => 'bg-amber-50 text-amber-800 border-amber-200',
    ];

    public static function label(string $status): string
    {
        // Status yang belum masuk peta (misalnya `siap_dicek` sebelum feature 4
        // selesai) tetap terbaca manusia: underscores jadi spasi.
        return self::PETA[$status][0] ?? ucfirst(str_replace('_', ' ', $status));
    }

    public static function badge(string $status): string
    {
        return self::PETA[$status][1] ?? self::BAKU_BADGE;
    }

    public static function titik(string $status): string
    {
        return self::PETA[$status][2] ?? self::BAKU_TITIK;
    }

    public static function nada(string $nada): string
    {
        return self::NADA[$nada] ?? self::NADA['proses'];
    }

    /**
     * Semua status yang punya palet sendiri, untuk dipakai tes dan data chip.
     *
     * @return list<string>
     */
    public static function statusTerdaftar(): array
    {
        return array_keys(self::PETA);
    }

    /** Selesai dengan Catatan memakai status `selesai` tetapi labelnya berbeda. */
    public static function labelPesanan(Pesanan $pesanan): string
    {
        return $pesanan->selesai_dengan_catatan && $pesanan->status === Pesanan::STATUS_SELESAI
            ? 'Selesai dengan Catatan'
            : self::label($pesanan->status);
    }

    public static function badgePesanan(Pesanan $pesanan): string
    {
        return $pesanan->selesai_dengan_catatan && $pesanan->status === Pesanan::STATUS_SELESAI
            ? self::NADA['catatan']
            : self::badge($pesanan->status);
    }

    public static function titikPesanan(Pesanan $pesanan): string
    {
        return $pesanan->selesai_dengan_catatan && $pesanan->status === Pesanan::STATUS_SELESAI
            ? 'bg-amber-500'
            : self::titik($pesanan->status);
    }
}
