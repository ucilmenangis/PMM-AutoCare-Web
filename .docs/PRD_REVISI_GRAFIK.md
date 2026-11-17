# PRD Revisi Grafik (revisi dosen 13 November 2026)

Ditulis 17 November 2026. Isinya keputusan, keadaan sekarang, dan hasil review grafik dashboard. Pemilik pekerjaan:
**Alif** (web). Aplikasi mobile tidak ditambah grafik.

## 1. Masalah

Dosen meminta pergerakan data bengkel terlihat, bukan hanya angka hari ini. Admin dan pemilik harus bisa melihat
naik turunnya pesanan, mobil selesai, dan pendapatan dari hari ke hari.

## 2. Keputusan (ucil, 13 dan 16 November)

| Hal | Keputusan |
|---|---|
| Tempat | Dashboard admin (`/admin/dashboard`) dan halaman Laporan (`/admin/laporan`). Aplikasi mobile tidak |
| Data | Pesanan masuk dan mobil selesai per hari; pendapatan per hari dari pembayaran lunas, dipisah jasa dan sparepart; sparepart paling banyak dipakai dalam periode |
| Library | Chart.js (sudah disetujui) |
| Acuan | Grafik tren harian Shopmonkey Sales Summary dan grafik car count Tekmetric |
| Aksesibilitas | Setiap grafik punya tabel angka yang sama, supaya bisa dibaca tanpa JavaScript dan dicek manual |
| Zona waktu | Semua tanggal menurut kalender bengkel WIB, bukan UTC |

## 3. Keadaan sekarang

| Bagian | Keadaan | Letak |
|---|---|---|
| Dashboard: panel Perlu Tindakan, mini tren di kartu, grafik aktivitas dan biaya, pilihan 14/30/90 hari | Sudah di `main` (Alif, `02ecf11`, 16 Nov), perlu perbaikan di bagian 4 | `DashboardController`, `resources/views/dashboard/{grafik,mini-tren,perlu-tindakan,ringkasan}.blade.php`, `resources/js/grafik.js` |
| Laporan: grafik pendapatan, pesanan, sparepart terbanyak | Belum di `main`. Ada usulan di PR #1 (`9178adc`, `70a06af`); Alif yang memutuskan dipakai, diubah, atau dibuat sendiri | `resources/js/laporan-grafik.js` di branch `feat/alur-bengkel-web` |
| Test | Belum ada test untuk grafik dashboard | |

## 4. Hasil review grafik dashboard (17 November)

Dicek: kode, browser lebar laptop (14, 30, 90 hari) dan lebar HP 390 px, angka grafik dicocokkan ke database demo.
Angka sudah benar: pendapatan jasa + sparepart sama dengan jumlah bayar (Rp 545.000 dan Rp 440.000), tanggal jatuh di
hari WIB yang benar, tidak ada error console.

| # | Tingkat | Masalah | Perbaikan | Selesai bila |
|---|---|---|---|---|
| 1 | Sedang | Di lebar HP kedua grafik lebih lebar dari kartu (canvas 300 px, isi kartu 263 px); sisi kanan terpotong sehingga data hari ini hilang | Tambah `min-w-0` pada dua `<div class="space-y-3">` di `dashboard/grafik.blade.php` | Di lebar 390 px canvas tidak melebihi kartu dan titik hari ini terlihat |
| 2 | Sedang | Tidak ada test | Tulis test di bagian 5 | Test gagal sebelum perbaikan, lulus sesudahnya |
| 3 | Kecil | Mini tren di kartu ikut rentang; pada 90 hari kartu berisi 90 batang rapat, padahal komentarnya 14 hari | Mini tren selalu 14 hari (`RENTANG_BAKU`), atau ubah komentar dan tampilannya | Kartu berisi 14 batang di semua pilihan rentang |
| 4 | Kecil | Garis melengkung (`tension: 0.25`) membuat jumlah bulat terlihat punya nilai di antara hari | `tension: 0` | Garis lurus antar titik |
| 5 | Kecil | Tabel angka urut dari tanggal terlama; pada 90 hari data hari ini harus digulir ke bawah | Urutkan terbaru di atas (grafik tetap kiri ke kanan) | Baris pertama tabel adalah hari ini |
| 6 | Kecil | `estimasiMenunggu`, `perluPenugasan`, `belumDatang` dihitung dua kali per halaman; `belumDatang` memuat semua pesanan diterima ke memori | Hitung sekali di `index()` lalu dipakai kartu dan panel | Satu kali hitung per angka |
| 7 | Catatan | Pendapatan dashboard dihitung dari rincian jasa dan sparepart; halaman Laporan memakai jumlah bayar. Sekarang sama. Kalau biaya inap (PR #1) di-merge, angkanya akan beda | Putuskan saat review PR #1: tambah kolom biaya inap di grafik, atau pakai jumlah bayar | Dashboard dan Laporan menunjukkan total yang sama untuk hari yang sama |
| 8 | Catatan | Commit grafik juga mengubah pencarian, warna status, pelacak, dan tabel pesanan | Lain kali satu fitur satu commit | |

## 5. Test yang perlu ditulis

Di `tests/Feature/Admin/` (nama file bebas, misalnya `DashboardGrafikTest.php`):

1. Pesanan dengan `waktu_pesan` 17:30 UTC dihitung di tanggal WIB berikutnya.
2. Pesanan lunas masuk ke tanggal bayar, bukan tanggal pesan; jasa dan sparepart yang tidak disetujui tidak dihitung.
3. Pesanan selesai dihitung dari riwayat status `selesai`, bukan `updated_at`.
4. `?rentang=30` menghasilkan 30 baris tabel; `?rentang=7` atau teks asing kembali ke 14.
5. Panel Perlu Tindakan: baris bernilai nol tidak tampil; saat semua nol tampil "Semua pesanan sudah di jalur".
6. Pemilik bisa membuka dashboard dan melihat grafik (read-only).

## 6. Selesai bila

- Temuan 1 sampai 6 diperbaiki, test bagian 5 lulus, `php artisan test --compact` hijau.
- Grafik dicek di browser lebar laptop dan HP, dengan data demo (`SKRIP_DEMO.md` bagian 1).
- Grafik halaman Laporan diputuskan (pakai usulan PR #1 atau buat sendiri) dan memenuhi bagian 2.
- Exception flow dan skala UI dicatat di `.docs/EXCEPTION_FLOW_DAN_UI.md`.
