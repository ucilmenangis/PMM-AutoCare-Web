# Naskah Video Demo PMM AutoCare

Ditulis 24 November 2026, dari `SKRIP_DEMO.md` (gladi bersih 24 November lulus). Target sekitar
10 menit. Narasi ditulis untuk dibaca santai; boleh diubah dengan kata sendiri.

## Video jadi (Remotion, 24 November 2026)

Video dibuat otomatis tanpa rekam layar: `~/dev/pmmauto/video/out/pmm-autocare-demo.mp4`
(1920 × 1080, 2 menit 28 detik, narasi suara AI `id-ID-GadisNeural`, teks bawah per kalimat).
Proyek di `~/dev/pmmauto/video/` (di luar repo):

- `naskah.json`: 12 adegan (masalah, solusi, 8 langkah alur, laporan pemilik, penutup) beserta narasi dan gambar.
- `public/shots/`: tangkapan layar asli aplikasi (emulator, APK rilis) dan panel web dari gladi 24 November.
- `node buat-narasi.mjs`: buat ulang MP3 narasi dan `src/durasi.json` setelah naskah diubah.
- `node still-adegan.mjs [id]`: render gambar diam tiap adegan ke `out/` untuk dicek.
- `npm run render`: render MP4. `npm run studio`: pratinjau di browser.

Tabel adegan di bawah adalah versi rekam manual dan tetap berlaku bila video perlu direkam ulang.

## Persiapan rekaman

1. Ikuti `SKRIP_DEMO.md` bagian 1 (30 menit sebelum demo): seed ulang database demo, server port
   8011 `APP_ENV=demo`, scheduler, emulator dengan APK rilis `--dart-define=API_BASE_URL=http://10.0.2.2:8011`.
   Seed di **hari yang sama** dengan rekaman, karena data contoh dihitung dari tanggal seed.
2. Layar: kiri browser panel admin (1440 × 900, zoom 100%), kanan jendela emulator Pixel 7.
   Rekam dengan OBS (dua sumber jendela berdampingan) atau Screen Studio.
3. Tutup notifikasi Mac (Jangan Ganggu), kosongkan tab browser lain, matikan suara emulator.
4. Akun: pelanggan baru dibuat di adegan 2 (Dewi), admin `rahmat.hidayat@pmm-automotive.com`,
   pemilik `sutrisno.hadi@pmm-automotive.com`, semua password `password`.
5. Rekam per adegan, lalu sambung. Kalau salah, ulang adegannya saja. Adegan 5 dan 6 punya batas
   jawab 2 menit: rekam berurutan tanpa jeda lama.

## Adegan

| # | Waktu | Layar | Yang dilakukan | Narasi |
|---|---|---|---|---|
| 1 | 0:00–0:45 | Judul, lalu Beranda aplikasi dan dashboard web | Tampilkan logo, lalu kedua aplikasi | "PMM AutoCare adalah sistem pemesanan dan pengelolaan servis bengkel mobil. Pelanggan memakai aplikasi Android untuk booking dan memantau servis, sedangkan admin dan pemilik bengkel memakai panel web." |
| 2 | 0:45–1:45 | Aplikasi | Daftar akun Dewi (coba ketik huruf di nomor HP), tambah mobil `n1234xy`, coba plat `N 4321 EF` | "Pelanggan mendaftar sendiri. Nomor HP hanya menerima angka. Plat nomor dirapikan otomatis, dan plat yang sudah dipakai akun lain ditolak supaya satu mobil tidak punya dua pemilik." |
| 3 | 1:45–2:45 | Aplikasi | Pesan Servis: pilih mobil, tanggal besok, tunjukkan slot penuh tidak muncul, pilih 08.30, tulis keluhan, konfirmasi | "Pelanggan memilih jadwal yang masih tersedia. Slot yang penuh atau ditutup bengkel tidak ditampilkan. Pelanggan cukup menulis keluhan, karena layanan dan biaya ditentukan bengkel setelah memeriksa mobil." |
| 4 | 2:45–3:45 | Web, lalu aplikasi | Dashboard: pesanan baru, Proses Pesanan, terima dengan Hendra dan perkiraan selesai. Di aplikasi buka detail | "Admin menerima pesanan dan menugaskan mekanik. Sistem menolak mekanik yang sedang mengerjakan mobil lain di jadwal yang sama. Di aplikasi, pelanggan melihat pelacak enam langkah dan perkiraan selesai." |
| 5 | 3:45–5:00 | Web, lalu aplikasi | Mobil Datang, catat estimasi Tune Up dan busi dengan alasan. Coba Mulai Kerjakan (ditolak). Di aplikasi: Tolak busi dengan alasan, Setuju tune up | "Setelah mobil diperiksa, bengkel mengirim estimasi. Mekanik tidak boleh mulai sebelum pelanggan menjawab. Pelanggan memilih per item: busi ditolak, tune up disetujui. Bengkel hanya mengerjakan yang disetujui, jadi tidak ada tagihan kejutan." |
| 6 | 5:00–6:00 | Web, lalu aplikasi | Mulai Kerjakan, catat sparepart tambahan filter udara dengan alasan. Di aplikasi Setuju | "Kalau di tengah pengerjaan ditemukan kerusakan lain, tambahannya juga harus disetujui pelanggan. Kalau tidak dijawab sampai batas waktu, sistem menolaknya otomatis." |
| 7 | 6:00–7:00 | Web, lalu aplikasi | Siap Dicek: kirim form tes kosong (ditolak), isi lengkap. Di aplikasi: Mobil sudah oke | "Sebelum diserahkan, mekanik wajib mencatat uji akhir. Pelanggan datang mencoba mobilnya. Kalau masih bermasalah, mobil kembali dikerjakan; kalau sudah oke, pesanan selesai." |
| 8 | 7:00–8:00 | Web, lalu aplikasi | Catat Pembayaran Tunai. Di aplikasi: pelacak Lunas, kartu garansi, Lihat Nota, Unduh PDF | "Pembayaran diselesaikan di kasir, tunai atau transfer yang dicek dari mutasi. Setelah lunas, nota digital bisa diunduh dan garansi servis 14 hari dimulai." |
| 9 | 8:00–9:00 | Aplikasi akun Agus | Pesanan Agus B 3939 AG (selesai, lunas): kartu Garansi servis, Ajukan Garansi, pilih jadwal, konfirmasi. Tunjukkan label "Garansi dari PMM-..." | "Kalau keluhan yang sama muncul lagi dalam empat belas hari setelah lunas, pelanggan cukup menekan Ajukan Garansi dan memilih jadwal. Pesanan garansi terhubung ke pesanan asal; jasanya gratis, sparepart baru tetap dibayar." |
| 10 | 9:00–9:45 | Web pemilik, lalu aplikasi | Login pemilik: laporan dengan grafik, tanpa tombol ubah. Coba login pemilik di aplikasi | "Pemilik melihat laporan pendapatan dan produktivitas, tetapi tidak bisa mengubah data. Aplikasi hanya untuk pelanggan." |
| 11 | 9:45–10:00 | Beranda aplikasi | Penutup | "Itulah PMM AutoCare: booking, persetujuan biaya, pemeriksaan akhir, pembayaran, dan garansi dalam satu alur. Terima kasih." |

## Suara narasi (AI)

File di `~/dev/pmmauto/video/narasi/`, satu MP3 per adegan (`01.mp3` sampai `11.mp3`), dibuat
dengan suara Microsoft Neural lewat `edge-tts`: `gadis/` (perempuan, total sekitar 3 menit) dan
`ardi/` (laki-laki, sekitar 2 menit 20 detik). Narasi lebih pendek dari adegan: sisa waktu diisi
klik tanpa suara atau dipercepat saat menyunting.

Cara pakai: rekam layar per adegan tanpa suara, lalu di penyunting video tempel MP3 adegan yang
sama di awal klipnya.

## Hal yang perlu diperhatikan saat rekam

- Adegan 6: batas jawab sparepart tambahan di database demo hanya 2 menit. Langsung pindah ke aplikasi.
- Aplikasi: tarik layar ke bawah perlahan untuk memuat ulang setelah aksi di web.
- Login web dikunci 60 detik setelah 5 kali salah password; ketik pelan.
- Detail web setelah Mobil Datang masih menampilkan kalimat "Pelanggan dijadwalkan datang ..." di atas
  "Mobil sudah datang di bengkel." (temuan gladi 24 November, bagian web). Gulir cepat melewatinya
  atau tunggu perbaikan Alif.
