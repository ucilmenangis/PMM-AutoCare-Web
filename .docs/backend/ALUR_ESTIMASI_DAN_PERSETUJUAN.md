# Alur Estimasi Awal dan Persetujuan Tambahan

Status: **keputusan ucil 13-14 November sudah ditetapkan**, lihat
`.docs/PEMBAGIAN_TUGAS_ALUR_BENGKEL.md`. Fitur 1 (persetujuan estimasi awal)
sudah dikerjakan untuk web tanggal 14 November.
Tanggal awal dokumen: 13 November 2026.

## Revisi 27 November 2026: tambahan tanpa batas jawab

Keputusan ucil 27 November, setelah teman satu kelompok menemukan tombol
persetujuan "hilang" (item sudah ditolak otomatis karena batas 2 menit di
`.env.demo`) dan setelah riset aturan bengkel di AS (izin wajib sebelum
tambahan dikerjakan, izin lisan lewat telepon dicatat bengkel, tidak ada
penolakan otomatis karena waktu: Illinois Automotive Repair Act, Colorado MVRA,
BAR California):

- Tambahan saat **Dikerjakan** tidak punya batas jawab (`batas_jawab_at` null)
  dan tidak pernah ditolak otomatis. Pengingat tetap dikirim sekali setelah 60 menit.
- Admin mencatat jawaban yang disampaikan lewat telepon di detail pesanan
  ("Catat jawaban dari telepon"): disetujui, atau ditolak dengan alasan wajib
  (misalnya pelanggan tidak bisa dihubungi). Endpoint web
  `POST /admin/pesanan/{id}/layanan|sparepart/{detail}/jawaban`, kolom
  `dicatat_admin`, notifikasi "Persetujuan Dicatat Bengkel".
- Selesai tetap ditolak selama ada item menunggu, jadi admin wajib menelepon
  lalu mencatat jawabannya.
- **Estimasi awal tidak berubah:** batas 1 hari, lalu pesanan dibatalkan.
- Aplikasi: item yang ditolak tidak lagi hilang tanpa jejak; rincian menulis
  "Busi Iridium tidak dijawab, otomatis ditolak." atau "ditolak lewat telepon".

Baris di bawah yang menyebut batas 2 jam untuk tambahan adalah catatan lama.

## Revisi 14 November 2026

Keputusan ucil mengubah bagian "Keputusan yang perlu didiskusikan":

- Booking boleh hanya berisi keluhan; admin mencatat estimasi setelah mobil diperiksa.
- Estimasi awal **wajib disetujui** pelanggan, batas 24 jam, pengingat saat sisa 3 jam.
- Mulai Kerjakan diblokir selama ada item menunggu atau belum ada item disetujui.
- Semua estimasi ditolak atau kedaluwarsa: pesanan dibatalkan, kuota kembali, tanpa biaya.
- Item pilihan pelanggan saat booking tetap otomatis disetujui.
- Laporan mekanik tetap luring; belum ada akun mekanik.

## 1. Tujuan

Dokumen ini mencatat alur servis versi ucil dan membandingkannya dengan kode
yang sudah ada. Tujuannya supaya tim memutuskan bersama bagian yang masih
terbuka sebelum ada implementasi lanjutan.

Alur versi ucil:

1. Pelanggan booking dan menulis keluhan.
2. Admin menerima pesanan dan menugaskan mekanik.
3. Mobil diperiksa mekanik secara luring.
4. Mekanik melapor kepada admin: apa yang perlu diservis dan sparepart apa
   yang perlu diganti.
5. Admin mencatat jasa + sparepart sebagai estimasi awal.
6. Mekanik mulai mengerjakan.
7. Bila menemukan kerusakan lain, admin menambah jasa atau sparepart dengan
   alasan wajib.
8. Sistem mengirim notifikasi ke pelanggan berisi alasan dan item tambahan.
9. Pelanggan menyetujui atau menolak dari aplikasi, tanpa batas waktu. Bila
   belum dijawab, admin menelepon lalu mencatat jawabannya di web.
10. Bila disetujui, mekanik melanjutkan dan item masuk tagihan. Bila ditolak
    atau tidak dijawab, item tidak ditagihkan.
11. Setelah selesai, total = estimasi awal + tambahan yang disetujui.

## 2. Apa yang sudah ada di kode

| Langkah | Kode | Status |
|---|---|---|
| Booking dengan keluhan | `StorePesananRequest`, `BookingService::buatPesanan` | ada. `detail_layanan` boleh kosong. |
| Admin menerima dan menugaskan mekanik | `PesananStatusController::terima`, `PenugasanMekanikService` | ada. |
| Admin mencatat estimasi awal sparepart | `PesananController::catatSparepart` | ada. Pada status `menunggu`/`diterima` langsung masuk tagihan tanpa persetujuan. |
| Admin mengubah jasa estimasi awal | `PesananController::edit/update`, form Ubah Pesanan | ada, tetapi mengganti seluruh daftar jasa. Tidak ada form tambah jasa per item. |
| Tambah jasa saat dikerjakan + alasan wajib | `JasaTambahanController::store`, `JasaTambahanService::tambah` | ada. Hanya status `dikerjakan`, alasan minimal 10 karakter. |
| Tambah sparepart saat dikerjakan + alasan wajib | `PesananController::catatSparepart`, `SparepartService::catatPemakaian` | ada. Status `menunggu`, stok belum berkurang. |
| Notifikasi ke pelanggan | `PersetujuanTambahanService::kabariDitambah` | ada. Isi pesan: nama item, nominal, batas waktu. **Belum memuat alasan.** |
| Batas jawab tambahan | Dihapus 27 November; `batasJawabBaru()` null untuk tambahan | ada. |
| Pengingat 60 menit | `config('app.persetujuan_pengingat_menit')` = 60, `ingatkan()` | ada, dikirim sekali. |
| Tolak otomatis | `KedaluwarsaPersetujuanTambahan` (`persetujuan:kedaluwarsa`, tiap 5 menit) | ada, hanya untuk estimasi awal sejak 27 November. |
| Catat jawaban telepon | `JawabanPersetujuanController`, `POST /admin/pesanan/{id}/layanan|sparepart/{detail}/jawaban` | ada (27 November). |
| Setuju/tolak dari aplikasi | `POST /api/v1/pesanan/{id}/layanan/{detail}/setujui|tolak`, padanan sparepart | ada. |
| Total hanya dari yang disetujui | `PersetujuanTambahanService::hitungUlangTotal` | ada. Dihitung ulang dari SUM, bukan increment. |
| Pesanan tidak bisa selesai saat masih menunggu | `PesananStatusController::selesai` | ada. |

Test yang menjaga alur ini: `tests/Feature/PersetujuanJasaTest.php` dan
`tests/Feature/PersetujuanSparepartTest.php`.

## 3. Selisih dengan alur versi ucil

Bagian ini yang belum dikerjakan. Belum ada keputusan, jadi jangan diubah dulu.

1. **Notifikasi belum memuat alasan.**
   `PersetujuanTambahanService::kabariDitambah` hanya mengirim nama item,
   nominal, dan batas waktu. Pelanggan belum tahu kenapa item itu perlu.
2. **Aplikasi belum bisa membedakan jenis notifikasi.**
   `NotifikasiResource` hanya mengirim `judul`, `pesan`, `waktu_kirim`,
   `dibaca`, dan `id_pesanan`. `jenis` dan `data` tidak dikirim, sehingga
   aplikasi tidak bisa langsung membuka layar persetujuan yang tepat.
3. **Belum ada form tambah jasa pada status `diterima`.**
   Saat ini jasa estimasi awal diubah lewat Ubah Pesanan yang mengganti
   seluruh daftar. Kalau alur ucil mengharapkan admin menambah jasa satu per
   satu setelah laporan mekanik, form terpisah belum ada.
4. **Jasa yang ditolak tidak bisa diajukan lagi.**
   `JasaTambahanController::store` memakai aturan unik `id_layanan` per
   pesanan tanpa melihat status persetujuan. Bila pelanggan menolak lalu
   berubah pikiran pada pengerjaan yang sama, admin belum punya jalur untuk
   mengajukan ulang.
5. **Laporan mekanik masih luring.**
   Tidak ada akun, peran, atau layar mekanik. Mekanik melapor secara lisan,
   admin yang mencatat. Ini sesuai kode sekarang, tetapi berbeda bila dosen
   mengharapkan laporan digital.

## 4. Keputusan yang perlu didiskusikan

| Pertanyaan | Pilihan | Rekomendasi |
|---|---|---|
| Booking memuat pilihan jasa atau hanya keluhan? | (a) tetap pilih jasa, (b) hanya keluhan | (b) bila estimasi memang berasal dari pemeriksaan mekanik. Backend sudah mendukung `detail_layanan` kosong. |
| Estimasi awal perlu persetujuan pelanggan? | (a) perlu, (b) tidak perlu | (b) tidak perlu. Estimasi adalah hasil pemeriksaan, bukan temuan tambahan. |
| Notifikasi per item atau digabung? | (a) satu per item, (b) satu per pengajuan | (a) mengikuti perilaku sekarang, perubahan paling kecil. |
| Laporan mekanik cukup luring? | (a) cukup luring, (b) perlu akun mekanik | (a) untuk lingkup sekarang. (b) adalah fitur baru yang besar. |
| Pelanggan perlu diberi tahu bila admin mengubah estimasi setelah booking? | (a) perlu, (b) tidak | (a) perlu, supaya total yang dilihat pelanggan tidak berubah diam-diam. |
| Item ditolak boleh diajukan ulang? | (a) boleh, (b) tidak | (a) boleh, dengan alasan baru dan batas waktu baru. |

## 5. Exception flow

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Pelanggan tidak menjawab tambahan | Pengingat sekali pada menit ke-60, item tetap menunggu. Admin menelepon lalu mencatat jawaban di web. | ditangani (`PersetujuanJasaTest`, `PersetujuanSparepartTest`, 27 Nov) |
| Pelanggan tidak bisa dihubungi | Admin mencatat "Ditolak" dengan alasan wajib; item tidak ditagih, pesanan bisa diselesaikan | ditangani (27 Nov) |
| Pelanggan menekan setuju dua kali | Keputusan kedua ditolak `PERSETUJUAN_SUDAH_DIPUTUSKAN`. | ditangani |
| Dua perangkat membuka layar persetujuan bersamaan | Baris dikunci `lockForUpdate`; satu keputusan menang, yang lain mendapat pesan sudah diputuskan. | ditangani |
| Stok sparepart habis saat pelanggan menyetujui | Persetujuan ditolak, notifikasi stok kurang, total tidak berubah. | ditangani |
| Pemilik atau pelanggan lain mencoba memutuskan | 403 `FORBIDDEN`. | ditangani |
| Admin menambah item saat pesanan terminal | Ditolak karena status tidak termasuk `STATUS_BOLEH_RINCIAN`. | ditangani |
| Pesanan diselesaikan saat masih ada item menunggu | Ditolak, admin diminta menunggu keputusan. | ditangani |
| Notifikasi persetujuan tidak sampai (aplikasi tertutup) | Tidak ada push; pelanggan hanya melihat saat membuka aplikasi. Batas waktu tetap berjalan. | ditunda: push notification di luar lingkup |
| Jasa ditolak lalu ingin diajukan lagi | Belum ada jalur. | belum (keputusan nomor 6) |
| Admin mengubah estimasi setelah booking | Pelanggan tidak menerima notifikasi. | belum (keputusan nomor 5) |

## 6. Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Pilih jasa tambahan | 10 sampai 40 layanan aktif | Combobox dengan pencarian, bukan `<select>` biasa | Daftar layanan bisa bertambah; select biasa menyulitkan pencarian. |
| Pilih sparepart tambahan | 50 sampai 300 sparepart | Combobox dengan pencarian | Sama, dan stok harus terlihat saat memilih. |
| Daftar item menunggu persetujuan di aplikasi | 1 sampai 5 item per pesanan | Daftar kartu dengan tombol Setuju/Tolak per item | Keputusan berlaku per item, bukan satu pesanan. |
| Riwayat tambahan yang sudah diputuskan | 1 sampai 10 | Daftar dengan label status dan alasan | Admin perlu melihat apa yang ditolak dan sebabnya. |

Setiap daftar wajib punya keadaan kosong, gagal memuat, dan sedang memuat.

## 7. Bukti visual

Belum ada yang dilihat di browser pada sesi ini.

| Jalur | Dilihat di | Hasil |
|---|---|---|
| Tambah jasa saat dikerjakan, lalu pelanggan setuju | Panel Servis dan aplikasi mobile | [not verified] |
| Tambah sparepart saat dikerjakan, lalu pelanggan menolak | Panel Servis dan aplikasi mobile | [not verified] |
| Tambahan tidak dijawab, admin mencatat jawaban telepon | Panel web dan aplikasi, database demo, 27 Nov | Lulus: label "Disetujui lewat telepon", total naik ke Rp 520.000; aplikasi menulis "ditolak lewat telepon" |
| Coba selesaikan pesanan saat item masih menunggu | Panel Servis | [not verified] |
| Pemilik membuka Panel Servis (read-only) | Panel Servis sebagai pemilik | [not verified] |

## 8. Risiko dan saran

1. Notifikasi tanpa alasan membuat pelanggan memutuskan tanpa informasi.
   Ini perbaikan kecil dan sebaiknya dikerjakan lebih dulu.
2. Tanpa push notification, pelanggan bisa lama tidak membuka aplikasi. Karena
   itu admin menelepon dan mencatat jawabannya, sama seperti bengkel sungguhan.
3. Perubahan estimasi setelah booking tanpa pemberitahuan berisiko
   menimbulkan sengketa total tagihan.
4. Menambah peran mekanik adalah fitur baru: login, layar laporan, dan
   pembatasan akses. Jangan dicampur dengan perbaikan notifikasi.

## 9. Rujukan file

- `app/Services/PersetujuanTambahanService.php`
- `app/Services/JasaTambahanService.php`
- `app/Services/SparepartService.php`
- `app/Http/Controllers/Admin/JasaTambahanController.php`
- `app/Http/Controllers/Admin/PesananController.php`
- `app/Http/Controllers/Admin/PesananStatusController.php`
- `app/Console/Commands/KedaluwarsaPersetujuanTambahan.php`
- `app/Http/Resources/Api/V1/NotifikasiResource.php`
- `config/app.php`
- `routes/web.php`, `routes/api.php`, `routes/console.php`
- `tests/Feature/PersetujuanJasaTest.php`, `tests/Feature/PersetujuanSparepartTest.php`
- `.docs/EXCEPTION_FLOW_DAN_UI.md`, `.docs/backend/konsep_api.md`
