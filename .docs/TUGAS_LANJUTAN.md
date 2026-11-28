# Tugas Lanjutan: Perbaikan Alur Bisnis

Untuk: tim web PMM AutoCare
Diperbarui: 29 Oktober 2026
Konteks lengkap: `.docs/AUDIT_ALUR_BISNIS.md` (20 temuan dan contoh pertanyaan dosen)

## Sudah selesai, jangan dikerjakan ulang

| No | Perbaikan | Commit |
|---|---|---|
| 1 | Pendapatan laporan hanya dari pesanan selesai | `a0a65e1` |
| 2 | Kuota efektif saat booking tidak melebihi jumlah mekanik aktif, juga untuk slot yang sudah ada | `bcc56fc` |
| 3 | Jam slot yang sudah punya pesanan aktif tidak bisa dipindah (kuota dan status tetap boleh diubah) | `68ea3b2` |
| 4 | Pesanan menunggu yang slotnya berakhir ditolak otomatis (command `pesanan:kedaluwarsa`, tiap 15 menit); tombol Terima menolak slot yang sudah lewat | `e2fc932` |
| 5 | Mobil dengan pesanan aktif tidak bisa dipesan lagi | `38cf08e` |
| 6 | Kuota slot maksimal sama dengan jumlah mekanik aktif (dikerjakan Alif) | `cf6ebdd` |
| 8 | Tiap layanan maksimal 1 per pesanan | `f26a881` |
| 9 | Jam operasional 08:30 sampai 17:30 sesuai Instagram resmi PMM, slot tidak boleh tumpang tindih (aturan tumpang tindih dari Alif) | `c7cbea6`, `cf6ebdd` |
| 15 | Mekanik yang masih bertugas tidak bisa dinonaktifkan | `d1c7b94` |
| Baru | Jadwal otomatis: slot harian dibuka dari template (jumlah + durasi di env), tiap 00:00 WIB (command `slot:buat-otomatis`) | `357680b` |
| 7 | Tim mekanik per mobil (1 sampai 3, satu penanggung jawab); mekanik tidak bentrok di slot yang sama atau saat sedang mengerjakan mobil lain. Menggantikan aturan awal Alif `dda28c5` atas keputusan ucil 29 Okt | `PenugasanMekanikService` |
| 10 | Pemakaian sparepart maksimal 50 per pencatatan (dikerjakan Alif) | `115c40b` |
| 11 | Target deadline maksimal 30 hari ke depan (dikerjakan Alif) | `115c40b` |
| 12 | Pembayaran dicatat admin (lunas, pilih metode) dan tampil di nota; sparepart tambahan saat dikerjakan menunggu persetujuan pelanggan | `408bc9c` |
| 18 | No HP pelanggan 10 sampai 13 angka | sudah lewat `ValidasiNama::ATURAN_NO_HP` |
| 19 | Plat tidak bisa diubah saat mobil punya pesanan aktif; mobil tanpa riwayat bisa dihapus | `9f2f713` |
| 15, 20 | Test CRUD mekanik dan sparepart, termasuk mekanik bertugas tidak bisa dinonaktifkan atau dihapus | `4a19886` |
| 14 | Alih tugas mekanik: ganti penanggung jawab di tengah pengerjaan | `PenugasanMekanikService::gantiPenanggungJawab` |
| Baru | Persetujuan sparepart: pengingat 60 menit, otomatis ditolak 120 menit (command `sparepart:kedaluwarsa`) | `SparepartService` |
| Baru | Skala UI: cari sparepart saat catat pemakaian, cari dan halaman master sparepart, slot dikelompokkan per tanggal | `.docs/EXCEPTION_FLOW_DAN_UI.md` |
| Baru | Pelanggan tidak datang (pesanan dibatalkan) atau datang terlambat (jadi walk-in), setelah toleransi 15 menit | `PesananKedatanganController` |
| Baru | Catatan pembayaran yang salah dibatalkan dengan alasan lalu dicatat ulang, jejak di riwayat | `PembayaranController::destroy` |

Seluruh test lulus: 435 test.

Pengaturan ada di `config/app.php`: `jam_buka`, `jam_tutup`, `toleransi_telat_menit`, `template_slot_harian`, `template_slot_durasi`, `persetujuan_batas_menit`, `persetujuan_pengingat_menit`.

Penolakan otomatis dan jadwal otomatis hanya berjalan kalau scheduler aktif. Di server: cron menjalankan `php artisan schedule:run` tiap menit. Di laptop: `php artisan schedule:work`.

## Aturan kerja

- `git pull` dulu, lalu `php artisan test --compact`. Harus lulus semua.
- Setiap perbaikan diberi feature test, satu commit per perbaikan.
- Setelah mengubah file PHP, jalankan `vendor/bin/pint --dirty`.
- Pesan commit singkat berformat `fix: ...`, tanpa baris `Co-Authored-By`.
- Pesan error untuk pengguna ditulis dalam bahasa Indonesia yang jelas, menyebut alasannya.
- Jam operasional dan kuota jangan ditulis ulang sebagai angka tetap. Pakai `config('app.jam_buka')`, `config('app.jam_tutup')`, dan `SlotJadwal::jumlahMekanikAktif()`.

## Sisa pekerjaan

Daftar di audit sudah selesai kecuali yang ditunda di bawah. Test untuk no 6 dan 9 ada di `tests/Feature/Admin/SlotKapasitasJamTest.php`.

### Cukup siapkan jawaban, jangan dikerjakan sekarang

- No 13 (kelola layanan dan harga dari web): sudah dibuat 11 November 2026 sebagai menu Layanan (`LayananController`, `LayananTest`).
- Exception flow per fitur ada di `.docs/EXCEPTION_FLOW_DAN_UI.md`; per 11 November tidak ada yang berstatus `belum`.
- Servis yang lama atau menginap: slot adalah jadwal kedatangan mobil, bukan lama pengerjaan. Lama pengerjaan diatur lewat deadline (`target_selesai_at`) yang bisa lintas hari dan bisa dijadwalkan ulang.

### Revisi dosen 13 November 2026: grafik (dashboard sudah, perlu perbaikan; Laporan belum; tugas Alif)

Status, hasil review 17 November, dan test yang perlu ditulis ada di `.docs/PRD_REVISI_GRAFIK.md`.

Dosen minta grafik supaya pergerakan data terlihat. Keputusan ucil (13 Nov), diubah 16 Nov:

- Tempat: halaman Laporan web (`/admin/laporan`, `LaporanController`, `ReportService`) **dan** dashboard admin
  (`/admin/dashboard`, `DashboardController`). Perubahan 16 Nov: dashboard juga perlu menunjukkan pergerakan data
  (revisi dosen untuk halaman dashboard), jadi kalimat lama "Dashboard dan aplikasi tidak ditambah grafik" dicabut.
  Aplikasi mobile tetap tanpa grafik.
- Bentuk di dashboard: blok "Perlu Tindakan Hari Ini" (antrean per alasan, lengkap dengan batas waktu dan aksi
  bawaan), kartu statistik bertambah status baru (`siap_dicek`, menunggu persetujuan), mini tren 14 hari per kartu
  berupa SVG, lalu dua panel grafik (aktivitas harian dan pendapatan harian jasa vs sparepart) dengan tabel data
  terlihat sebagai penyelesai aksesibilitas.
- Data: keuangan (pendapatan per hari dari pembayaran lunas, dipisah jasa dan sparepart), pesanan dan mobil (pesanan masuk dan mobil selesai per hari), sparepart (paling banyak dipakai dalam periode).
- Library: Chart.js (dependency baru, disetujui ucil).
- Acuan: grafik tren harian Shopmonkey Sales Summary dan grafik car count Tekmetric.
- Setelah grafik selesai: tes visual menyeluruh web dan emulator sesuai `.docs/SKRIP_DEMO.md`.

## Sebelum demo

- Demo memakai database terpisah `PMM_AUTOCARE_DEMO` yang diisi ulang dari seed sebelum demo, jadi kondisi database lokal utama tidak berpengaruh. Langkah lengkapnya di `.docs/SKRIP_DEMO.md`.
- Database lokal utama: pesanan menunggu lama dengan slot yang sudah lewat ditolak otomatis oleh `pesanan:kedaluwarsa` begitu scheduler jalan (terjadi 30 Oktober untuk `PMM-20260929-001` dan `-002`).

### Revisi dosen 17 November 2026: flow akhir servis (sudah diimplementasikan; web Alif, mobile Ucil)

Tes mekanik sebelum Siap Dicek, biaya servis ulang, dan Selesai dengan Catatan sudah ada di kode dan
migrasinya. Sisa: test khusus aturan baru dan bukti visual. Rincian di
`.docs/PRD_REVISI_FLOW_AKHIR_SERVIS.md`.

### Revisi garansi 19 November 2026 (sudah diimplementasikan; web Alif, mobile Ucil)

Garansi dihitung dari lunas, Bukan Garansi, garansi hangus boleh diajukan ulang, tetap boleh saat diblokir,
Rp 0 lunas otomatis. Diimplementasikan di `239c5ce`; test lama disesuaikan 28 November. Rincian di
`.docs/PRD_REVISI_GARANSI.md`.

### Usulan 21 November 2026: verifikasi OTP lewat email (sudah diimplementasikan di balik flag)

Lupa password, verifikasi daftar, dan ganti email memakai kode OTP lewat SMTP Gmail. Kode backend dan mobile
sudah ada; `OTP_AKTIF` default `false`. Sisa: aktivasi di server dan uji ulang emulator, di
`.docs/PRD_OTP_REGISTRASI_MOBILE.md`.

### 27 November 2026: unduh PDF laporan bengkel (selesai; web Alif)

Laporan pemilik bisa diunduh sebagai PDF A4 portrait, khusus role pemilik, maksimal 5 bulan per berkas.
Commit `1748535`. Rincian di `.docs/PRD_EKSPOR_PDF_LAPORAN.md` dan
`.docs/PRD_REVISI_TAMPILAN_PDF_LAPORAN.md`.
