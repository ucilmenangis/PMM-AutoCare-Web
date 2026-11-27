# Claude Handoff: pmmauto-web

Diperbarui 14 November 2026. Dicek langsung ke kode.

## Keadaan

- Branch kerja: `main`, commit langsung ke `main`. Push dilakukan ucil sendiri.
- Test: `php artisan test --compact` lulus 460 test (SQLite in-memory).
- Aplikasi mobile ada di `../pmmauto_mobile`, handoff-nya di `HANDOFF.md` repo itu.

## Baca dulu

1. `AGENTS.md`
2. `.docs/TUGAS_LANJUTAN.md` (yang sudah dan belum dikerjakan)
3. `.docs/backend/konsep_api.md` dan `API.md` (kontrak API)
4. `.docs/status_implementasi.md`
5. `.docs/EXCEPTION_FLOW_DAN_UI.md` (exception flow dan skala UI per fitur, pegangan menjawab dosen; tambah baris setiap ada fitur baru)
6. `.docs/SKRIP_DEMO.md` (persiapan demo dengan database `PMM_AUTOCARE_DEMO` lewat `.env.demo`, alur utama, skenario exception, pertanyaan dosen, hasil verifikasi)
7. `.docs/DEPLOY_SERVER.md` (belum ada hosting; langkah pasang, `.env`, cron, dan APK untuk server)
8. `.docs/PEMBAGIAN_TUGAS_ALUR_BENGKEL.md` (fitur berikutnya: estimasi, kedatangan, blokir, Siap Dicek, denda inap, garansi; web Alif, mobile ucil)

## Perubahan 29 Oktober 2026

- `GET /api/v1/pesanan?status=a,b` menerima beberapa status dipisah koma.
- `DELETE /api/v1/mobil/{id}` hanya untuk mobil tanpa pesanan sama sekali (`MOBIL_PUNYA_RIWAYAT`), karena FK `tb_pesanan.id_mobil` memakai cascade delete.
- Plat mobil tidak bisa diubah selama ada pesanan aktif (`MOBIL_SEDANG_DIPESAN`).
- Tim mekanik: satu mobil 1 sampai 3 mekanik (`Pengerjaan::MEKANIK_PER_MOBIL_MAKS`), satu penanggung jawab dan maksimal dua pembantu (kolom `tb_pengerjaan.peran`). Aturan di `PenugasanMekanikService`: mekanik tidak boleh memegang dua mobil di slot yang sama; walk-in dan "Mulai Kerjakan" ditolak bila anggota tim sedang mengerjakan mobil lain. Pembantu bisa ditambah atau dilepas selama pesanan diterima atau dikerjakan (`dilepas_at`); penanggung jawab tidak bisa dilepas. Menggantikan aturan lama "satu mekanik satu pesanan aktif".
- Sejak merge Alif (Oktober 2026): validasi panel admin ditulis langsung di controller dengan `$request->validate()`, tidak ada lagi Form Request di `app/Http/Requests/Admin`. Aksi status pesanan (terima, tolak, kerjakan, selesai, reschedule) ada di `PesananStatusController`.
- Sparepart yang dicatat saat pesanan `dikerjakan` berstatus `menunggu` (kolom `tb_detail_sparepart.status_persetujuan`). Stok dan total baru berubah setelah pelanggan setujui lewat `POST /api/v1/pesanan/{id}/sparepart/{detail}/setujui`. Pesanan tidak bisa diselesaikan selama ada yang menunggu.
- Pembayaran dicatat admin di detail pesanan selesai (`POST /admin/pesanan/{id}/pembayaran`), selalu lunas sebesar `total_biaya`. Nota dan detail API mengirim `pembayaran`.
- Target deadline maksimal 30 hari ke depan; pemakaian sparepart maksimal 50 per pencatatan.

## Perubahan 30 Oktober 2026

- Persetujuan: kolom `batas_jawab_at`, `diingatkan_at`, `ditolak_otomatis`, `dicatat_admin` di `tb_detail_layanan` dan `tb_detail_sparepart`. Command `persetujuan:kedaluwarsa` (tiap 5 menit) mengirim satu pengingat; hanya estimasi awal yang ditolak otomatis setelah batas. Tambahan saat dikerjakan tidak punya batas sejak 27 November.
- Ganti penanggung jawab (#14 alih tugas): `PUT /admin/pesanan/{id}/mekanik/penanggung-jawab`. Penanggung jawab baru wajib bebas bentrok; yang lama dihapus bila belum mulai, atau ditandai dilepas bila sudah mulai. `Pesanan::pengerjaan()` mengurutkan tim aktif dan penanggung jawab lebih dulu.
- Skala UI: pilih sparepart di detail pesanan memakai dropdown dengan kotak cari (`pasangPilihCari` di `app.js`, dipakai juga untuk pilih pelanggan); master sparepart punya cari dan 15 per halaman; komponen `<x-navigasi-halaman>` dipakai daftar pesanan dan sparepart; pilih slot dikelompokkan per tanggal.
- Kedatangan pelanggan (`PesananKedatanganController`, logika di `PesananService`): setelah jam mulai slot + `toleransi_telat_menit` (15), admin menandai Tidak Datang (dibatalkan, kuota kembali, mekanik belum mulai dihapus) atau Jadikan Walk-in (slot dilepas, tim tetap). Pesanan tanpa slot bisa ditandai Tidak Datang kapan saja.
- Pembayaran pindah ke `PembayaranController` (`store`, `destroy`). Batal pembayaran wajib alasan; baris `tb_pembayaran` dihapus (kolom `id_pesanan` unik) dan data lamanya disimpan di `tb_riwayat_status` dengan `jenis_peristiwa = pembayaran_dibatalkan`.
- `RiwayatStatus::judul()` memberi judul timeline per jenis peristiwa; dipakai panel web dan dikirim API sebagai `judul`.
- Laporan pemilik web (`/admin/laporan`, dari branch Alif `feat/laporan-owner`, di-merge 30 Okt). Perhitungan bersama API dan web ada di `ReportService`: pendapatan dari pembayaran lunas menurut `waktu_bayar`; produktivitas menghitung pesanan menurut `waktu_mulai` mekanik pertama, bukan baris `tb_pengerjaan`; aturan rentang di `ReportService::masalahRentang()`. Halaman tidak me-redirect saat filter ditolak, karena redirect ke URL sebelumnya bisa berputar.

## Perubahan 31 Oktober 2026

- Deadline saat terima pesanan dihitung dari `Pesanan::waktuMulaiSlot()` bila slot masih nanti, atau dari sekarang bila slot sudah mulai atau tanpa slot (`PesananStatusController::simpanPenerimaan`). Pratinjau modal terima (`perbaruiPreviewSelesai` di `app.js`) memakai aturan sama lewat `data-mulai-slot` di tiga tombol Proses Pesanan.
- Nota API mengirim `waktu_selesai` (riwayat status `selesai` terakhir); aplikasi memakainya sebagai tanggal servis.
- Verifikasi aplikasi lengkap dengan APK rilis ada di `.docs/SKRIP_DEMO.md` bagian 6. PMM buka setiap hari, jadi slot hari Minggu memang benar.
- Menu Pelanggan (`PelangganController`, `/admin/pelanggan`, diubah 4 Nov): hanya kelola data akun. Cari nama, HP, email, atau plat, 15 per halaman; Ubah (`PUT`) menyimpan nama dan no HP di `tb_user` dan `tb_pelanggan` sekaligus, email ke `tb_user`; Hapus (`DELETE`) hanya akun tanpa pesanan, menghapus user (pelanggan dan mobil ikut cascade) dan tokennya. Mobil hanya ditampilkan. Password Baru opsional di form Ubah untuk pelanggan yang lupa: bila diisi, password diganti dan semua token Sanctum dicabut; tidak ada email sama sekali. Tidak ada buat akun dan pindah pemilik (keputusan ucil 4 Nov). Pemilik hanya melihat (kolom Aksi tidak dicetak). Kendaraan hanya ditambah pelanggan dari aplikasi; admin tidak bisa membuat, mengubah, atau menghapus kendaraan pelanggan. Tampilan tabel responsif dari Alif (`pelanggan/tabel-pelanggan.blade.php`, di-merge 4 Nov dengan tombol Ubah dan Hapus). Plat duplikat di API memakai `App\Rules\PlatBelumTerdaftar`.
- Pencarian global di navbar (Alif, `PencarianController`, `Pesanan::scopeCari`) di-merge 31 Okt tanpa konflik isi; dicek di browser bersama pratinjau modal terima.
- Mekanik multi-keahlian (Alif, `9d9e4ab`, di-merge 1 Nov): `tb_mekanik_keahlian`, 1 sampai 4 keahlian huruf kecil per mekanik, ejaan disamakan dengan kosakata yang ada. Kolom `tb_mekanik.spesialis` dihapus; API tetap mengirim `spesialis` (keahlian pertama) plus `keahlian` (array). Test lama sudah memakai `keahlian`, test rencana ada di `MekanikMultiKeahlianTest`. Fixture test membuat mekanik dengan keahlian lewat `Mekanik::buat($data, $keahlian)`.
- Tanda "Cocok" di modal terima (1 Nov): tombol Proses Pesanan membawa `data-kategori` dari `Pesanan::kategoriKeahlian()`, mekanik di modal membawa `data-keahlian`, lalu `tandaiMekanikCocok()` di `app.js` memberi tanda saat modal dibuka. Tidak memblokir penugasan.

## Perubahan 9 November 2026

- Sparepart tambahan saat `dikerjakan` wajib punya alasan (`tb_detail_sparepart.alasan`, migration `2026_11_09_081815`). Form catat sparepart menampilkan isian alasan hanya saat dikerjakan; baris di admin dan API (`DetailSparepartResource`) membawa alasannya.
- Nota API menambah `nama_pelanggan` dan `nama_mekanik` (`Pesanan::namaTimMekanik()`) untuk layar nota desain 09.
- `.docs/business-analyst-requirements.md` dicek ulang ke kode: 17 dari 20 temuan selesai.

## Perubahan 11 November 2026

- Token aplikasi berlaku 30 hari (`config/sanctum.php`, `SANCTUM_EXPIRATION_MINUTES`); `sanctum:prune-expired` harian di `routes/console.php`.
- Pesanan menyimpan salinan `plat_nomor`, `merk`, `tipe` (migration `2026_11_10_164306`, diisi dari mobil untuk baris lama). `Pesanan::kendaraan()` dipakai semua tampilan; pesanan yang masih berjalan ikut diperbarui saat mobil diubah (`Mobil::booted`), yang sudah selesai tidak.
- Menu Layanan (`LayananController`, `resources/views/layanan/`): tambah, ubah, cari, 15 per halaman, nonaktifkan, hapus hanya yang belum pernah dipesan; pemilik hanya melihat. Kategori dipilih dari keahlian mekanik (`MekanikKeahlian::kosakata()`) ditambah "perawatan rutin" dan kategori lama.
- Jasa tambahan saat `dikerjakan` menunggu persetujuan pelanggan seperti sparepart. Kolom persetujuan di `tb_detail_layanan` (migration `2026_11_10_164715`), aturan bersama di trait `MenungguPersetujuan` dan `PersetujuanTambahanService`; form dan Batal di `JasaTambahanController`; API `layanan/{id_detail}/setujui|tolak`. Command `sparepart:kedaluwarsa` diganti `persetujuan:kedaluwarsa` untuk keduanya.
- `tb_keluhan_tambahan` dihapus (migration `2026_11_10_165532`); tidak pernah diisi.
- Sidebar Filter Status di halaman detail dan buat pesanan dulu selalu 0; jumlahnya sekarang dari `Pesanan::jumlahPerStatus()`.
- Semua 20 temuan BA selesai; `.docs/PRD_FITUR_TERTUNDA.md` § 2.4, 2.5, 8.2 dicek ulang ke kode.

## Perubahan 13 November 2026

- Mulai Kerjakan tidak lagi mewajibkan layanan (keputusan ucil): layanan baru jelas setelah mobil diperiksa. Tandai Selesai mewajibkan minimal satu jasa atau sparepart `disetujui` (`PesananStatusController::selesai`).
- Revisi dosen soal grafik: dashboard sudah dibuat Alif (`02ecf11`), halaman Laporan belum. Hasil review dan sisa pekerjaan di `.docs/PRD_REVISI_GRAFIK.md`; dikerjakan Alif (web saja).
- Pelacak pesanan 5 langkah di kartu judul detail pesanan (`App\Support\PelacakPesanan`, `pesanan/pelacak.blade.php`), sama dengan aplikasi. Kotak "Alasan Penolakan" lama dihapus karena alasannya sudah di keterangan pelacak.
- Merge Alif `5c541cc` (14 Nov): aturan global `border-radius: 5px` di `app.css` dimatikan, jadi titik pelacak kembali bulat; `schedule/sidebar.blade.php` dihapus karena tidak dipakai. `.gitignore` Alif sempat mengabaikan seluruh folder `tests`; dikembalikan ke `/test` (`09c1293`).

## Perubahan 14 November 2026

- Aplikasi mobile hanya untuk pelanggan; web untuk admin dan pemilik. Login API menolak admin dan pemilik (`403`, "Akun ini hanya untuk panel web.").
- Dihapus: API `/api/v1/admin/*` (deadline, overdue, reschedule) dan `/api/v1/reports/*`, beserta `Api\V1\Admin\DeadlineController`, `Api\V1\ReportController`, request-nya, `PesananDeadlinePolicy`, middleware `EnsureUserCanViewReports`, dan `DeadlineService::saranTargetSelesai`. Aturan reschedule dan laporan yang dulu dites lewat API sekarang dites lewat panel web (`RescheduleWebTest`, `LaporanTest`).
- Kunci idempotensi deadline dihapus (migration `2026_11_14_065527`); panel web cukup memakai versi deadline.

## Perubahan 28 November 2026

- Pelanggan boleh batal kapan saja sebelum mobil datang: `Pesanan::dapatDibatalkan()` hanya memeriksa status dan `datang_at`. `batasBatal()`, config `batas_batal_menit`, `batas_batal_at`, dan `BATAS_BATAL_LEWAT` dihapus.
- `pesanan:kedatangan` menghanguskan pesanan saat bengkel tutup di hari slot (`Pesanan::bengkelSudahTutupHariSlot()`, `jam_tutup`), bukan saat slot berakhir.
- Teks "biaya inap" dan "denda inap" diganti "biaya penitipan"; nama kolom dan field API tidak berubah.
- Panel Perlu Tindakan menambah tiga baris (`DashboardController::perluTindakan`): mobil datang tanpa estimasi lebih dari 1 jam, tambahan belum dijawab lebih dari `persetujuan_pengingat_menit`, dan selesai belum lunas. Tabel "Titik tunggu" di `.docs/EXCEPTION_FLOW_DAN_UI.md` wajib diisi untuk setiap status atau penantian baru.

## Perubahan 27 November 2026

- Tambahan saat dikerjakan tanpa batas jawab: `batasJawabBaru()` null untuk tambahan, `lewatBatasJawab()` hanya untuk estimasi awal. Config `persetujuan_batas_menit` dan baris `PERSETUJUAN_BATAS_MENIT` di `.env.demo` dihapus.
- Admin mencatat jawaban telepon: `JawabanPersetujuanController`, rute `admin.pesanan.layanan.jawaban` dan `admin.pesanan.sparepart.jawaban`, form di `pesanan/label-persetujuan.blade.php`.
- Migration `2026_11_27_152718_add_dicatat_admin_to_detail_tables` menambah kolom `dicatat_admin` (additive).

## Perubahan 16 November 2026

- Kedatangan mobil dicatat lewat dashboard atau detail; scheduler `pesanan:kedatangan` mengirim pengingat dan membatalkan otomatis setelah slot habis. Pembatalan pelanggan untuk pesanan diterima dibatasi dua jam sebelum slot.
- Migration `2026_11_16_000001_add_kedatangan_to_tb_pesanan_table` menambah waktu kedatangan, tidak datang, dan penanda dua pengingat.
- Tiga tidak datang dalam 30 hari memblokir booking selama 30 hari. Maafkan atau Buka Blokir mencatat `dimaafkan_at` tanpa menghapus riwayat; migration `2026_11_16_000002_add_dimaafkan_to_tb_pesanan_table` menambah kolom tersebut.
- Migration `2026_11_16_000003_add_siap_dicek_to_tb_pesanan_table` menambah status Siap Dicek, waktu masuk dan jumlah servis ulang. Keputusan pelanggan atau admin memakai `PemeriksaanService`.
- Biaya inap dihitung `pesanan:biaya-inap`; migration `2026_11_16_000004_add_biaya_inap_to_tb_pesanan_table` menambah batas ambil, biaya dan penanda pengingat. API aturan tersedia tanpa token.
- Garansi 14 hari terhubung ke pesanan asal; migration `2026_11_16_000005_add_pesanan_asal_to_tb_pesanan_table` menambah relasi. Tarif jasa garansi nol, sparepart tetap normal.

## Migration

Semua migration bersifat additive, kecuali dua. `2026_10_29_010313_add_status_persetujuan_to_tb_detail_sparepart_table`: baris lama otomatis `disetujui`. `2026_10_29_064727_add_peran_dan_dilepas_to_tb_pengerjaan_table`: baris lama menjadi penanggung jawab. `2026_10_30_070929_add_batas_jawab_to_tb_detail_sparepart_table`: kolom baru nullable. `2026_11_09_081815_add_alasan_to_tb_detail_sparepart_table`: kolom baru nullable, baris lama berisi `null`. `2026_11_10_164306_add_kendaraan_to_tb_pesanan_table`: salinan plat, merk, tipe diisi dari mobil. `2026_11_10_164715_add_persetujuan_to_tb_detail_layanan_table`: baris lama otomatis `disetujui`. `2026_11_10_165532_drop_tb_keluhan_tambahan_table` menghapus tabel yang tidak pernah diisi. `2026_10_31_061704_create_tb_pemindahan_mobil_table` membuat tabel yang dihapus lagi oleh `2026_11_04_072958_drop_tb_pemindahan_mobil_table` (fitur pindah pemilik dibatalkan); file pembuatnya sudah dihapus dari repo. `2026_10_31_000001_create_tb_mekanik_keahlian_table` menyalin `spesialis` ke tabel baru, lalu `2026_10_31_000002_drop_spesialis_from_tb_mekanik_table` **menghapus kolom** `spesialis`; rollback hanya mengembalikan keahlian pertama. Jangan pernah `migrate:fresh` di database yang berisi data.

`2026_11_14_065527_drop_idempotency_key_from_tb_jadwal_pesanan_table` menghapus kolom `idempotency_key` (hanya diisi API admin yang sudah dihapus); rollback membuat kolomnya lagi dalam keadaan kosong.

Per 1 November 2026 belum ada server sama sekali, dan database lokal hanya berisi data dummy (dikonfirmasi ucil), jadi migration di atas aman dijalankan tanpa backup. Aturan backup sebelum migrate berlaku begitu bengkel mulai memasukkan data asli.

## Jebakan

- Total biaya, nota, dan laporan hanya menghitung jasa dan sparepart `disetujui`. Kode baru yang menjumlah `detailLayanan` atau `detailSparepart` wajib memakai scope `disetujui()`.
- `lockForUpdate()` tidak berefek di SQLite; uji kuota bersamaan di MySQL.
- Scheduler wajib jalan di server (`schedule:run` tiap menit); tanpa itu persetujuan jasa dan sparepart tidak pernah otomatis ditolak.
- Blade tidak bisa mem-parse `@json(...)` yang terpecah beberapa baris. Siapkan datanya di `@php` dulu.
