<?php

namespace Database\Seeders;

use App\Models\JenisLayanan;
use App\Models\Mekanik;
use App\Models\Mobil;
use App\Models\Pelanggan;
use App\Models\Pengerjaan;
use App\Models\Pesanan;
use App\Models\SlotJadwal;
use App\Models\Sparepart;
use App\Models\User;
use App\Services\BiayaInapService;
use App\Services\DeadlineService;
use App\Services\JasaTambahanService;
use App\Services\PenugasanMekanikService;
use App\Services\PersetujuanTambahanService;
use App\Services\SparepartService;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class PesananSeeder extends Seeder
{
    public function __construct(
        private SparepartService $sparepartService,
        private DeadlineService $deadlineService,
        private JasaTambahanService $jasaTambahanService,
        private PenugasanMekanikService $penugasanService,
        private PersetujuanTambahanService $persetujuanService,
    ) {}

    /** Lama pengerjaan contoh untuk pesanan selesai. */
    private const LAMA_KERJA_MENIT = 90;

    /**
     * Pesanan contoh lintas status, lengkap dengan rincian layanan,
     * riwayat status, penugasan mekanik, dan notifikasi, agar setiap
     * layar aplikasi mobile punya data untuk ditampilkan.
     */
    public function run(): void
    {
        $admin = User::where('role', User::ROLE_ADMIN)->first();
        $budi = Pelanggan::whereHas('user', fn ($q) => $q->where('email', UserSeeder::EMAIL_BUDI))->first();
        $siti = Pelanggan::whereHas('user', fn ($q) => $q->where('email', UserSeeder::EMAIL_SITI))->first();

        if ($admin === null || $budi === null || $siti === null) {
            return;
        }

        $mobilBudi = Mobil::where('id_pelanggan', $budi->id_pelanggan)->orderBy('id_mobil')->get();
        $mobilSiti = Mobil::where('id_pelanggan', $siti->id_pelanggan)->orderBy('id_mobil')->get();

        // 1. Pesanan menunggu verifikasi admin (bisa dibatalkan pelanggan).
        $this->buatPesanan(
            pelanggan: $budi,
            mobil: $mobilBudi->first(),
            tanggal: today()->addDays(1)->toDateString(),
            jam: '08:30',
            keluhan: 'Mesin bergetar saat idling, oli sudah 6000 km.',
            layanan: [['Ganti Oli Mesin', 1], ['Servis Rem', 1]],
            status: Pesanan::STATUS_MENUNGGU,
            admin: $admin,
        );

        // 2. Pesanan diterima + mekanik ditetapkan.
        $diterima = $this->buatPesanan(
            pelanggan: $budi,
            mobil: $mobilBudi->skip(1)->first() ?? $mobilBudi->first(),
            tanggal: today()->addDays(2)->toDateString(),
            jam: '10:30',
            keluhan: 'Rem depan terasa berdecit saat mengerem.',
            layanan: [['Servis Rem', 1], ['Balancing & Spooring', 1]],
            status: Pesanan::STATUS_DITERIMA,
            admin: $admin,
        );

        Pengerjaan::create([
            'id_pesanan' => $diterima->id_pesanan,
            'id_mekanik' => Mekanik::whereHas('keahlian', fn ($q) => $q->where('keahlian', 'kaki-kaki'))->value('id_mekanik'),
            'dicatat_oleh' => $admin->id_user,
            'catatan' => 'Mekanik ditetapkan, menunggu jadwal pengerjaan.',
        ]);

        // Deadline dari jam mulai slot, lalu dijadwalkan ulang: riwayat deadline punya dua versi.
        $mulaiSlot = $diterima->waktuMulaiSlot();
        $this->deadlineService->setDeadline($diterima, $mulaiSlot->copy()->addMinutes(135)->utc(), 30, $admin->id_user);
        $this->deadlineService->reschedule(
            $diterima->fresh(), $mulaiSlot->copy()->addMinutes(240)->utc(), 30,
            'Kaki-kaki perlu dicek menyeluruh setelah spooring.', 1, $admin->id_user,
        );

        // 3. Pesanan sedang dikerjakan + sparepart dipakai.
        $dikerjakan = $this->buatPesanan(
            pelanggan: $siti,
            mobil: $mobilSiti->first(),
            tanggal: today()->toDateString(),
            jam: '08:30',
            keluhan: 'Tarikan mesin lemah dan bahan bakar boros.',
            layanan: [['Tune Up Mesin', 1], ['Ganti Filter Udara', 1]],
            status: Pesanan::STATUS_DIKERJAKAN,
            admin: $admin,
        );

        Pengerjaan::create([
            'id_pesanan' => $dikerjakan->id_pesanan,
            'id_mekanik' => Mekanik::whereHas('keahlian', fn ($q) => $q->where('keahlian', 'mesin'))->value('id_mekanik'),
            'dicatat_oleh' => $admin->id_user,
            'waktu_mulai' => $this->waktuMulaiKerja(today()->toDateString(), '08:30'),
            'catatan' => 'Pemeriksaan menyeluruh sistem pembakaran.',
        ]);

        $alasanTambahan = [
            'Filter Udara' => 'Filter udara kotor dan sobek di sisi kanan.',
            'Busi Iridium' => 'Elektroda busi sudah aus, mesin brebet saat idle.',
        ];
        foreach ($alasanTambahan as $nama => $alasan) {
            $this->tambahSparepart($dikerjakan, $nama, $nama === 'Busi Iridium' ? 4 : 1, $alasan);
        }

        // Tim dua mekanik, jasa tambahan menunggu jawaban, dan satu sparepart ditolak otomatis.
        $this->penugasanService->tambahPembantu(
            $dikerjakan,
            Mekanik::whereHas('keahlian', fn ($q) => $q->where('keahlian', 'body & cat'))->value('id_mekanik'),
            $admin->id_user,
        );
        $this->jasaTambahanService->tambah(
            $dikerjakan,
            JenisLayanan::where('nama_layanan', 'Balancing & Spooring')->value('id_layanan'),
            'Ban depan aus sebelah, setir menarik ke kiri.',
        );
        $this->tambahSparepart($dikerjakan, 'Kampas Rem Depan', 1, 'Kampas rem depan tinggal 2 mm.');
        $kampas = $dikerjakan->detailSparepart()->latest('id_detail')->first();
        app(SparepartService::class)->putuskanPersetujuan($dikerjakan, $kampas->id_detail, false, 'Ganti di servis berikutnya saja.', true);

        // Deadline dipasang saat mulai kerja; targetnya kini lewat 20 menit (Lewat Deadline).
        $sekarang = now();
        Carbon::setTestNow($this->waktuMulaiKerja(today()->toDateString(), '08:30'));
        $this->deadlineService->setDeadline($dikerjakan, $sekarang->copy()->subMinutes(20), 30, $admin->id_user);
        Carbon::setTestNow();

        // 4. Pesanan selesai (nota lengkap dengan jasa + sparepart).
        $selesai = $this->buatPesanan(
            pelanggan: $budi,
            mobil: $mobilBudi->first(),
            tanggal: today()->subDays(2)->toDateString(),
            jam: '10:30',
            keluhan: 'Servis rutin 10.000 km.',
            layanan: [['Ganti Oli Mesin', 1], ['Ganti Filter Udara', 1]],
            status: Pesanan::STATUS_SELESAI,
            admin: $admin,
        );

        Pengerjaan::create([
            'id_pesanan' => $selesai->id_pesanan,
            'id_mekanik' => Mekanik::whereHas('keahlian', fn ($q) => $q->where('keahlian', 'mesin'))->value('id_mekanik'),
            'dicatat_oleh' => $admin->id_user,
            'waktu_mulai' => $this->waktuMulaiKerja(today()->subDays(2)->toDateString(), '10:30'),
            'waktu_selesai' => $this->waktuMulaiKerja(today()->subDays(2)->toDateString(), '10:30')->addMinutes(self::LAMA_KERJA_MENIT),
            'catatan' => 'Servis selesai, kendaraan siap diambil.',
        ]);

        $this->tambahSparepart($selesai, 'Oli Mesin 5W-30', 2);
        $this->tambahSparepart($selesai, 'Filter Oli', 1);

        // 4b. Pesanan selesai kedua, supaya laporan punya lebih dari satu
        // titik data dan rasio non-tunai (temuan BA #2) menunjukkan angka
        // yang bermakna, bukan 0% atau 100%.
        $selesaiKedua = $this->buatPesanan(
            pelanggan: $siti,
            mobil: $mobilSiti->first(),
            tanggal: today()->subDays(5)->toDateString(),
            jam: '14:00',
            keluhan: 'Rem terasa kurang pakem.',
            layanan: [['Servis Rem', 1], ['Ganti Oli Mesin', 1]],
            status: Pesanan::STATUS_SELESAI,
            admin: $admin,
        );

        Pengerjaan::create([
            'id_pesanan' => $selesaiKedua->id_pesanan,
            'id_mekanik' => Mekanik::whereHas('keahlian', fn ($q) => $q->where('keahlian', 'kaki-kaki'))->value('id_mekanik'),
            'dicatat_oleh' => $admin->id_user,
            'waktu_mulai' => $this->waktuMulaiKerja(today()->subDays(5)->toDateString(), '14:00'),
            'waktu_selesai' => $this->waktuMulaiKerja(today()->subDays(5)->toDateString(), '14:00')->addMinutes(self::LAMA_KERJA_MENIT),
            'catatan' => 'Kampas rem depan diganti, kendaraan siap diambil.',
        ]);

        $this->tambahSparepart($selesaiKedua, 'Kampas Rem Depan', 1);

        // 5. Pesanan ditolak admin.
        $this->buatPesanan(
            pelanggan: $siti,
            mobil: $mobilSiti->first(),
            tanggal: today()->addDays(3)->toDateString(),
            jam: '13:30',
            keluhan: 'Ingin cat ulang seluruh body.',
            layanan: [['Cuci Mobil & Salon', 1]],
            status: Pesanan::STATUS_DITOLAK,
            admin: $admin,
            alasanTolak: 'Jadwal bengkel penuh untuk pengerjaan body & cat. Silakan pilih tanggal lain.',
        );

        // 6. Pesanan dibatalkan pelanggan (kuota sudah dikembalikan).
        $this->buatPesanan(
            pelanggan: $budi,
            mobil: $mobilBudi->first(),
            tanggal: today()->addDays(4)->toDateString(),
            jam: '15:30',
            keluhan: 'Rencana servis AC.',
            layanan: [['Servis Kelistrikan', 1]],
            status: Pesanan::STATUS_DIBATALKAN,
            admin: $admin,
        );

        // 7. Dua pesanan Rian diterima untuk slot hari ini 08:30 yang
        // pelanggannya belum datang: Xpander untuk demo Tidak Datang, Ertiga
        // untuk demo Jadikan Walk-in (panel muncul setelah 08:30 + toleransi).
        $rian = Pelanggan::whereHas('user', fn ($q) => $q->where('email', UserSeeder::EMAIL_RIAN))->first();
        $mobilRian = $rian === null ? collect() : Mobil::where('id_pelanggan', $rian->id_pelanggan)->orderBy('id_mobil')->get();
        $skenarioTelat = [
            ['AC kurang dingin dan ada bunyi dari kipas.', 'Servis Kelistrikan', 'kelistrikan'],
            ['Rem bunyi saat berhenti di turunan.', 'Servis Rem', 'kaki-kaki'],
        ];

        foreach ($mobilRian->take(2)->values() as $i => $mobil) {
            [$keluhan, $namaLayanan, $keahlian] = $skenarioTelat[$i];
            $belumDatang = $this->buatPesanan(
                pelanggan: $rian,
                mobil: $mobil,
                tanggal: today()->toDateString(),
                jam: '08:30',
                keluhan: $keluhan,
                layanan: [[$namaLayanan, 1]],
                status: Pesanan::STATUS_DITERIMA,
                admin: $admin,
            );

            Pengerjaan::create([
                'id_pesanan' => $belumDatang->id_pesanan,
                'id_mekanik' => Mekanik::whereHas('keahlian', fn ($q) => $q->where('keahlian', $keahlian))->value('id_mekanik'),
                'dicatat_oleh' => $admin->id_user,
                'catatan' => 'Menunggu kedatangan pelanggan.',
            ]);
        }

        foreach ([12, 6] as $hari) {
            $tanggal = today()->subDays($hari)->toDateString();
            $tidakDatang = $this->buatPesanan(
                $budi, $mobilBudi->first(), $tanggal, '08:30',
                'Pemeriksaan kendaraan sebelum perjalanan.', [['Tune Up Mesin', 1]],
                Pesanan::STATUS_DITERIMA, $admin,
            );
            $waktu = WaktuBisnis::gabung($tanggal, '10:30')->utc();
            $tidakDatang->update(['status' => Pesanan::STATUS_DIBATALKAN, 'tidak_datang_at' => $waktu]);
            $tidakDatang->slot->decrement('terisi');
            $tidakDatang->riwayatStatus()->create([
                'status' => Pesanan::STATUS_DIBATALKAN,
                'jenis_peristiwa' => 'tidak_datang',
                'keterangan' => 'Dibatalkan bengkel karena pelanggan tidak datang pada jadwal '.$tanggal.' pukul 08:30.',
                'waktu' => $waktu,
            ]);
            $this->kirimNotifikasi($tidakDatang, 'Pesanan Hangus', 'Pesanan dibatalkan karena Anda tidak datang. Silakan buat pesanan baru bila masih ingin servis.');
        }

        $agus = Pelanggan::whereHas('user', fn ($q) => $q->where('email', UserSeeder::EMAIL_AGUS))->firstOrFail();
        $mobilAgus = Mobil::where('id_pelanggan', $agus->id_pelanggan)->orderBy('id_mobil')->get();
        $mekanik = Mekanik::whereHas('keahlian', fn ($q) => $q->where('keahlian', 'mesin'))->value('id_mekanik');

        $siap = $this->buatPesanan(
            $agus, $mobilAgus[0], today()->subDays(6)->toDateString(), '13:30',
            'Mesin bergetar saat putaran rendah.', [['Tune Up Mesin', 1]],
            Pesanan::STATUS_DIKERJAKAN, $admin,
        );
        $mulai = $this->waktuMulaiKerja(today()->subDays(6)->toDateString(), '13:30');
        Pengerjaan::create([
            'id_pesanan' => $siap->id_pesanan, 'id_mekanik' => $mekanik,
            'dicatat_oleh' => $admin->id_user, 'waktu_mulai' => $mulai,
            'waktu_selesai' => now()->subDays(5),
        ]);
        $siap->update(['status' => Pesanan::STATUS_SIAP_DICEK, 'datang_at' => $mulai, 'siap_dicek_at' => now()->subDays(5)]);
        $this->tambahSparepart($siap, 'Filter Udara', 1);
        $this->catatRiwayat($siap, Pesanan::STATUS_DITERIMA, $admin->id_user, 'Mobil tiba di bengkel.', $mulai->copy()->subMinute(), 'mobil_datang');
        $this->catatRiwayat($siap, Pesanan::STATUS_SIAP_DICEK, $admin->id_user, 'Mobil siap dicoba pelanggan.', now()->subDays(5));
        $siap->tesAkhirSemua()->create([
            'id_mekanik' => $mekanik,
            'putaran' => 0,
            'keluhan_teratasi' => true,
            'uji_jalan' => true,
            'cek_keselamatan' => true,
            'catatan' => 'Getaran mesin hilang setelah tune up dan uji jalan 10 menit.',
            'dicatat_oleh' => $admin->id_user,
            'waktu' => now()->subDays(5),
        ]);
        $this->kirimNotifikasi($siap, 'Mobil Siap Dicek', 'Mobil Anda siap dicoba di bengkel.');
        app(BiayaInapService::class)->perbarui($siap);

        $ulang = $this->buatPesanan(
            $agus, $mobilAgus[1], today()->subDays(3)->toDateString(), '08:30',
            'Suara mesin terdengar saat berjalan.', [['Tune Up Mesin', 1]],
            Pesanan::STATUS_DIKERJAKAN, $admin,
        );
        $mulai = $this->waktuMulaiKerja(today()->subDays(3)->toDateString(), '08:30');
        Pengerjaan::create([
            'id_pesanan' => $ulang->id_pesanan, 'id_mekanik' => Mekanik::where('nama', 'Joko Susilo')->firstOrFail()->id_mekanik,
            'dicatat_oleh' => $admin->id_user, 'waktu_mulai' => $mulai,
        ]);
        $ulang->update(['datang_at' => $mulai, 'servis_ulang' => 1]);
        $this->catatRiwayat($ulang, Pesanan::STATUS_DITERIMA, $admin->id_user, 'Mobil tiba di bengkel.', $mulai->copy()->subMinute(), 'mobil_datang');
        $this->catatRiwayat($ulang, Pesanan::STATUS_SIAP_DICEK, $admin->id_user, 'Mobil siap dicoba pelanggan.', $mulai->copy()->addHours(2));
        $ulang->tesAkhirSemua()->create([
            'id_mekanik' => Mekanik::where('nama', 'Joko Susilo')->firstOrFail()->id_mekanik,
            'putaran' => 0,
            'keluhan_teratasi' => true,
            'uji_jalan' => true,
            'cek_keselamatan' => true,
            'catatan' => 'Suara mesin sudah halus saat uji jalan pertama.',
            'dicatat_oleh' => $admin->id_user,
            'waktu' => $mulai->copy()->addHours(2),
        ]);
        $this->catatRiwayat($ulang, Pesanan::STATUS_DIKERJAKAN, $agus->id_user, 'Suara mesin masih terdengar saat berjalan.', $mulai->copy()->addHours(3), 'servis_ulang');
        $this->kirimNotifikasi($ulang, 'Servis Ulang', 'Mobil kembali dikerjakan setelah pemeriksaan pelanggan.');

        foreach ([[$mobilAgus[2], 3], [$mobilAgus[3], 8]] as [$mobil, $hari]) {
            $tanggal = today()->subDays($hari)->toDateString();
            $pesananSelesai = $this->buatPesanan(
                $agus, $mobil, $tanggal, '10:30', 'Mesin bergetar saat putaran rendah.',
                [['Tune Up Mesin', 1]], Pesanan::STATUS_SELESAI, $admin,
            );
            $mulai = $this->waktuMulaiKerja($tanggal, '10:30');
            $pesananSelesai->update(['datang_at' => $mulai, 'siap_dicek_at' => $mulai->copy()->addHour()]);
            Pengerjaan::create([
                'id_pesanan' => $pesananSelesai->id_pesanan, 'id_mekanik' => $mekanik,
                'dicatat_oleh' => $admin->id_user, 'waktu_mulai' => $mulai,
                'waktu_selesai' => $mulai->copy()->addMinutes(self::LAMA_KERJA_MENIT),
            ]);
            $this->catatRiwayat($pesananSelesai, Pesanan::STATUS_DITERIMA, $admin->id_user, 'Mobil tiba di bengkel.', $mulai->copy()->subMinute(), 'mobil_datang');
            $this->catatRiwayat($pesananSelesai, Pesanan::STATUS_SIAP_DICEK, $admin->id_user, 'Mobil siap dicoba pelanggan.', $mulai->copy()->addHour());
        }

        $garansi = $this->buatPesanan(
            $agus, $mobilAgus[3], today()->addDay()->toDateString(), '13:30',
            'Mesin masih bergetar saat putaran rendah.', [['Tune Up Mesin', 1]],
            Pesanan::STATUS_DITERIMA, $admin,
        );
        $garansi->update(['id_pesanan_asal' => $pesananSelesai->id_pesanan, 'total_biaya' => 0]);
        $garansi->detailLayanan()->update(['harga_jasa' => 0, 'subtotal' => 0]);
        Pengerjaan::create([
            'id_pesanan' => $garansi->id_pesanan, 'id_mekanik' => $mekanik,
            'dicatat_oleh' => $admin->id_user, 'catatan' => 'Menunggu kedatangan pelanggan.',
        ]);

        // Tandai pesanan yang lewat deadline, sama seperti scheduler tiap menit.
        Artisan::call('deadline:pantau');
    }

    /**
     * Buat satu pesanan beserta rincian layanan, riwayat status, notifikasi,
     * dan penyesuaian kuota slot.
     *
     * @param  array<int, array{0:string, 1:int}>  $layanan  [nama layanan, jumlah]
     */
    private function buatPesanan(
        Pelanggan $pelanggan,
        Mobil $mobil,
        string $tanggal,
        string $jam,
        string $keluhan,
        array $layanan,
        string $status,
        User $admin,
        ?string $alasanTolak = null,
    ): Pesanan {
        $slot = SlotJadwal::whereDate('tanggal', $tanggal)
            ->where('jam_mulai', $jam)
            ->first();

        $rincian = [];
        $total = 0.0;

        foreach ($layanan as [$namaLayanan, $jumlah]) {
            $master = JenisLayanan::where('nama_layanan', $namaLayanan)->first();

            if ($master === null) {
                continue;
            }

            $subtotal = (float) $master->harga_jasa * $jumlah;
            $total += $subtotal;

            $rincian[] = [
                'id_layanan' => $master->id_layanan,
                'jumlah' => $jumlah,
                'harga_jasa' => $master->harga_jasa,
                'subtotal' => $subtotal,
            ];
        }

        // Urutan waktu masuk akal: dipesan sehari sebelum jadwal, diterima sejam
        // kemudian, dikerjakan saat jadwal, selesai LAMA_KERJA_MENIT setelahnya.
        $jadwal = WaktuBisnis::gabung($tanggal, $jam)->utc();
        $waktuPesan = $jadwal->copy()->subDay()->min(now()->subHours(3));
        $mulaiKerja = $this->waktuMulaiKerja($tanggal, $jam);

        $pesanan = Pesanan::create([
            'kode_pesanan' => $this->kodePesanan($tanggal),
            'id_pelanggan' => $pelanggan->id_pelanggan,
            'id_mobil' => $mobil->id_mobil,
            'id_slot' => $slot?->id_slot,
            'keluhan' => $keluhan,
            'status' => $status,
            'kanal_pesan' => Pesanan::KANAL_MOBILE,
            'total_biaya' => $total,
            'waktu_pesan' => $waktuPesan,
            'alasan_tolak' => $alasanTolak,
        ]);

        $pesanan->detailLayanan()->createMany($rincian);

        // Kuota terpakai untuk semua status kecuali yang sudah dilepas.
        if ($slot !== null && ! in_array($status, [Pesanan::STATUS_DIBATALKAN, Pesanan::STATUS_DITOLAK], true)) {
            $slot->increment('terisi');
        }

        $this->catatRiwayat($pesanan, Pesanan::STATUS_MENUNGGU, $pelanggan->user->id_user, 'Pesanan diajukan melalui aplikasi mobile.', $waktuPesan);
        $this->kirimNotifikasi($pesanan, 'Pesanan Diterima Bengkel', 'Pesanan '.$pesanan->kode_pesanan.' telah kami terima dan sedang menunggu verifikasi admin.');

        if ($status !== Pesanan::STATUS_MENUNGGU) {
            $langkah = match ($status) {
                Pesanan::STATUS_DIKERJAKAN => [
                    Pesanan::STATUS_DITERIMA => $waktuPesan->copy()->addHour(),
                    Pesanan::STATUS_DIKERJAKAN => $mulaiKerja,
                ],
                Pesanan::STATUS_SELESAI => [
                    Pesanan::STATUS_DITERIMA => $waktuPesan->copy()->addHour(),
                    Pesanan::STATUS_DIKERJAKAN => $mulaiKerja,
                    Pesanan::STATUS_SELESAI => $mulaiKerja->copy()->addMinutes(self::LAMA_KERJA_MENIT),
                ],
                default => [$status => $waktuPesan->copy()->addHour()],
            };

            foreach ($langkah as $statusLangkah => $waktu) {
                $this->catatRiwayat($pesanan, $statusLangkah, $admin->id_user, $this->keteranganStatus($statusLangkah, $alasanTolak), $waktu);
            }
            $this->kirimNotifikasi($pesanan, $this->judulNotifikasi($status), $this->pesanNotifikasi($pesanan, $status, $tanggal, $jam));
        }

        return $pesanan;
    }

    private function tambahSparepart(Pesanan $pesanan, string $namaSparepart, int $jumlah, ?string $alasan = null): void
    {
        $sparepart = Sparepart::where('nama', $namaSparepart)->first();

        if ($sparepart === null) {
            return;
        }

        // Memakai service yang sama dengan aplikasi, supaya data contoh
        // konsisten: stok berkurang dan total_biaya dihitung ulang.
        $this->sparepartService->catatPemakaian($pesanan, $sparepart->id_sparepart, $jumlah, $alasan);
    }

    /** Jam mulai kerja: jam slot, atau satu jam lalu bila slot hari ini belum mulai. */
    private function waktuMulaiKerja(string $tanggal, string $jam): Carbon
    {
        return WaktuBisnis::gabung($tanggal, $jam)->utc()->min(now()->subHour());
    }

    private function kodePesanan(string $tanggal): string
    {
        $prefix = 'PMM-'.date('Ymd', strtotime($tanggal)).'-';
        $urutan = Pesanan::where('kode_pesanan', 'like', $prefix.'%')->count() + 1;

        return $prefix.str_pad((string) $urutan, 3, '0', STR_PAD_LEFT);
    }

    private function catatRiwayat(Pesanan $pesanan, string $status, ?int $idUser, string $keterangan, Carbon $waktu, string $jenis = 'status_changed'): void
    {
        $pesanan->riwayatStatus()->create([
            'status' => $status,
            'jenis_peristiwa' => $jenis,
            'keterangan' => $keterangan,
            'diubah_oleh' => $idUser,
            'waktu' => $waktu,
        ]);
    }

    private function kirimNotifikasi(Pesanan $pesanan, string $judul, string $pesan): void
    {
        $pesanan->notifikasi()->create([
            'judul' => $judul,
            'pesan' => $pesan,
            'waktu_kirim' => now()->subDays(random_int(0, 4)),
            'dibaca' => (bool) random_int(0, 1),
        ]);
    }

    private function keteranganStatus(string $status, ?string $alasanTolak): string
    {
        return match ($status) {
            Pesanan::STATUS_DITERIMA => 'Pesanan disetujui admin dan dijadwalkan.',
            Pesanan::STATUS_DIKERJAKAN => 'Kendaraan sedang dikerjakan mekanik.',
            Pesanan::STATUS_SELESAI => 'Pengerjaan selesai, kendaraan siap diambil.',
            Pesanan::STATUS_DITOLAK => $alasanTolak ?? 'Pesanan ditolak admin.',
            Pesanan::STATUS_DIBATALKAN => 'Pesanan dibatalkan oleh pelanggan.',
            default => 'Perubahan status pesanan.',
        };
    }

    private function judulNotifikasi(string $status): string
    {
        return match ($status) {
            Pesanan::STATUS_DITERIMA => 'Pesanan Diterima',
            Pesanan::STATUS_DIKERJAKAN => 'Servis Sedang Dikerjakan',
            Pesanan::STATUS_SELESAI => 'Servis Selesai',
            Pesanan::STATUS_DITOLAK => 'Pesanan Ditolak',
            Pesanan::STATUS_DIBATALKAN => 'Pesanan Dibatalkan',
            default => 'Pembaruan Pesanan',
        };
    }

    private function pesanNotifikasi(Pesanan $pesanan, string $status, string $tanggal, string $jam): string
    {
        $jadwal = date('d F Y', strtotime($tanggal)).' pukul '.$jam;

        return match ($status) {
            Pesanan::STATUS_DITERIMA => "Pesanan {$pesanan->kode_pesanan} Anda telah diterima dan dijadwalkan pada {$jadwal}.",
            Pesanan::STATUS_DIKERJAKAN => "Pesanan {$pesanan->kode_pesanan} sedang dikerjakan oleh mekanik kami.",
            Pesanan::STATUS_SELESAI => "Pesanan {$pesanan->kode_pesanan} telah selesai dikerjakan. Silakan cek nota pembayaran.",
            Pesanan::STATUS_DITOLAK => "Mohon maaf, pesanan {$pesanan->kode_pesanan} tidak dapat kami proses. {$pesanan->alasan_tolak}",
            Pesanan::STATUS_DIBATALKAN => "Pesanan {$pesanan->kode_pesanan} telah dibatalkan.",
            default => "Ada pembaruan pada pesanan {$pesanan->kode_pesanan}.",
        };
    }
}
