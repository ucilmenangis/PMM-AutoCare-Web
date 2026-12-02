<?php

namespace App\Services;

use App\Models\Mekanik;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Penugasan tim mekanik: 1 penanggung jawab, maksimal 2 pembantu.
 * Satu mekanik tidak boleh memegang dua mobil di slot sama atau dua mobil yang sedang dikerjakan.
 */
class PenugasanMekanikService
{
    /**
     * Simpan tim saat pesanan diterima; wajib dipanggil di dalam transaksi.
     *
     * @param  array<int, int>  $idPembantu
     *
     * @throws ValidationException bila ada mekanik yang bentrok
     */
    public function tugaskanTim(Pesanan $pesanan, int $idPenanggungJawab, array $idPembantu, int $idUser): void
    {
        $this->pastikanTidakBentrok($pesanan, [$idPenanggungJawab, ...$idPembantu], 'id_mekanik');

        $pesanan->pengerjaan()->create([
            'id_mekanik' => $idPenanggungJawab,
            'peran' => Pengerjaan::PERAN_PENANGGUNG_JAWAB,
            'dicatat_oleh' => $idUser,
        ]);

        foreach ($idPembantu as $idMekanik) {
            $pesanan->pengerjaan()->create([
                'id_mekanik' => $idMekanik,
                'peran' => Pengerjaan::PERAN_PEMBANTU,
                'dicatat_oleh' => $idUser,
            ]);
        }
    }

    /**
     * Tambah pembantu saat pesanan diterima atau dikerjakan. Dipanggil di dalam transaksi.
     *
     * @throws ValidationException bila tim penuh, mekanik sudah di tim, atau bentrok
     */
    public function tambahPembantu(Pesanan $pesanan, int $idMekanik, int $idUser): Pengerjaan
    {
        $tim = $pesanan->pengerjaan()->aktif()->lockForUpdate()->get();

        if ($tim->count() >= Pengerjaan::MEKANIK_PER_MOBIL_MAKS) {
            throw ValidationException::withMessages([
                'id_mekanik' => 'Satu mobil maksimal dikerjakan '.Pengerjaan::MEKANIK_PER_MOBIL_MAKS.' mekanik.',
            ]);
        }

        if ($tim->contains('id_mekanik', $idMekanik)) {
            throw ValidationException::withMessages(['id_mekanik' => 'Mekanik ini sudah ada di tim pesanan ini.']);
        }

        $this->pastikanTidakBentrok($pesanan, [$idMekanik], 'id_mekanik');

        return $pesanan->pengerjaan()->create([
            'id_mekanik' => $idMekanik,
            'peran' => Pengerjaan::PERAN_PEMBANTU,
            'dicatat_oleh' => $idUser,
            'waktu_mulai' => $pesanan->status === Pesanan::STATUS_DIKERJAKAN ? now() : null,
        ]);
    }

    /**
     * Lepas pembantu: sebelum mulai baris dihapus, setelah mulai disimpan dengan `dilepas_at` agar riwayat kerja tetap ada.
     *
     * @throws ValidationException bila yang dilepas penanggung jawab
     */
    public function lepasPembantu(Pesanan $pesanan, Pengerjaan $tugas): void
    {
        if ($tugas->penanggungJawab()) {
            throw ValidationException::withMessages([
                'id_mekanik' => 'Penanggung jawab tidak bisa dilepas. Gunakan Ganti Penanggung Jawab supaya mobil tetap punya penanggung jawab.',
            ]);
        }

        $this->lepas($tugas);
    }

    /**
     * Ganti penanggung jawab (misalnya sakit): pembantu bisa dinaikkan, atau mekanik lain yang tidak bentrok.
     * Wajib dipanggil di dalam transaksi.
     *
     * @throws ValidationException bila mekanik sama atau bentrok
     */
    public function gantiPenanggungJawab(Pesanan $pesanan, int $idMekanikBaru, int $idUser): Mekanik
    {
        $tim = $pesanan->pengerjaan()->aktif()->lockForUpdate()->get();
        $lama = $tim->first(fn (Pengerjaan $tugas) => $tugas->penanggungJawab());

        if ($lama?->id_mekanik === $idMekanikBaru) {
            throw ValidationException::withMessages(['id_mekanik' => 'Mekanik ini sudah menjadi penanggung jawab.']);
        }

        $pembantu = $tim->firstWhere('id_mekanik', $idMekanikBaru);

        if ($pembantu !== null) {
            $pembantu->update(['peran' => Pengerjaan::PERAN_PENANGGUNG_JAWAB]);
        } else {
            $this->pastikanTidakBentrok($pesanan, [$idMekanikBaru], 'id_mekanik');
            $pesanan->pengerjaan()->create([
                'id_mekanik' => $idMekanikBaru,
                'peran' => Pengerjaan::PERAN_PENANGGUNG_JAWAB,
                'dicatat_oleh' => $idUser,
                'waktu_mulai' => $pesanan->status === Pesanan::STATUS_DIKERJAKAN ? now() : null,
            ]);
        }

        if ($lama !== null) {
            $this->lepas($lama);
        }

        $baru = Mekanik::findOrFail($idMekanikBaru);
        $pesanan->notifikasi()->create([
            'judul' => 'Penanggung Jawab Diganti',
            'pesan' => "Mekanik penanggung jawab pesanan {$pesanan->kode_pesanan} sekarang {$baru->nama}.",
            'waktu_kirim' => now(),
            'dibaca' => false,
        ]);

        return $baru;
    }

    /** Sebelum mulai baris dihapus; setelah mulai disimpan dengan `dilepas_at` agar riwayat kerja tetap ada. */
    private function lepas(Pengerjaan $tugas): void
    {
        if ($tugas->waktu_mulai === null) {
            $tugas->delete();

            return;
        }

        $tugas->update(['dilepas_at' => now(), 'waktu_selesai' => now()]);
    }

    /**
     * Pesan penolakan bila ada anggota tim yang masih mengerjakan mobil lain; null bila semua siap.
     * Pembantu bisa dilepas, penanggung jawab tidak, jadi sarannya dibedakan.
     */
    public function alasanTimBelumSiap(Pesanan $pesanan): ?string
    {
        $tim = $pesanan->pengerjaan()->aktif()->get();
        $bentrok = $this->tugasLainYangBentrok($tim->pluck('id_mekanik'), $pesanan->id_pesanan, null)->first();

        if ($bentrok === null) {
            return null;
        }

        $nama = $bentrok->mekanik?->nama ?? 'Mekanik';
        $kode = $bentrok->pesanan->kode_pesanan;
        $penanggungJawab = $tim->firstWhere('id_mekanik', $bentrok->id_mekanik)?->penanggungJawab();

        return $penanggungJawab
            ? "{$nama} (penanggung jawab) masih mengerjakan {$kode}. Selesaikan pesanan itu dulu sebelum mulai mengerjakan mobil ini."
            : "{$nama} masih mengerjakan {$kode}. Selesaikan pesanan itu dulu, atau lepas {$nama} dari tim pesanan ini.";
    }

    /**
     * Mekanik aktif yang tidak bisa dipilih untuk pesanan ini: sedang mengerjakan mobil
     * lain, atau memegang pesanan lain di slot yang sama. Dipakai UI agar opsi dinonaktifkan.
     *
     * @return array<int, string> id_mekanik => alasan singkat
     */
    public function tidakTersediaUntuk(Pesanan $pesanan): array
    {
        $idAktif = Mekanik::where('aktif', true)->pluck('id_mekanik');
        $konflik = $this->tugasLainYangBentrok($idAktif, $pesanan->id_pesanan, $pesanan->id_slot);

        $hasil = [];

        foreach ($konflik as $tugas) {
            $id = (int) $tugas->id_mekanik;
            $kode = $tugas->pesanan?->kode_pesanan ?? 'pesanan lain';

            $hasil[$id] ??= $pesanan->id_slot !== null
                ? "bentrok jadwal dengan {$kode}"
                : "sedang mengerjakan {$kode}";
        }

        return $hasil;
    }

    /**
     * @param  array<int, int>  $idMekanik
     *
     * @throws ValidationException
     */
    private function pastikanTidakBentrok(Pesanan $pesanan, array $idMekanik, string $kolom): void
    {
        // Kunci baris mekanik agar dua admin tidak menugaskan orang yang sama bersamaan.
        Mekanik::whereIn('id_mekanik', $idMekanik)->lockForUpdate()->get();

        $bentrok = $this->tugasLainYangBentrok(collect($idMekanik), $pesanan->id_pesanan, $pesanan->id_slot)->first();

        if ($bentrok === null) {
            return;
        }

        $nama = $bentrok->mekanik?->nama ?? 'Mekanik';
        $alasan = $pesanan->id_slot !== null
            ? 'sudah memegang pesanan lain di jadwal yang sama'
            : 'sedang mengerjakan mobil lain';

        throw ValidationException::withMessages([
            $kolom => "{$nama} {$alasan} ({$bentrok->pesanan->kode_pesanan}). Pilih mekanik lain.",
        ]);
    }

    /**
     * Penugasan lain milik mekanik ini yang bentrok. Pesanan berslot: slot yang sama.
     * Tanpa slot (walk-in atau mulai kerjakan): pesanan lain yang sedang dikerjakan.
     *
     * @param  Collection<int, int>  $idMekanik
     * @return Collection<int, Pengerjaan>
     */
    private function tugasLainYangBentrok(Collection $idMekanik, int $idPesanan, ?int $idSlot): Collection
    {
        return Pengerjaan::with(['mekanik', 'pesanan'])
            ->whereIn('id_mekanik', $idMekanik)
            ->tugasBerjalan()
            ->where('id_pesanan', '!=', $idPesanan)
            ->whereHas('pesanan', fn ($q) => $idSlot !== null
                ? $q->where('id_slot', $idSlot)
                : $q->where('status', Pesanan::STATUS_DIKERJAKAN))
            ->get();
    }
}
