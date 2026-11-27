# Pembagian Tugas: Alur Bengkel Baru

Ditulis 14 November 2026. Isinya keputusan ucil tanggal 13 dan 14 November setelah revisi dosen. Fitur 1 web dikerjakan Alif 15 November. Mulai 16 November, karena waktu sampai presentasi tinggal sekitar seminggu, ucil meminta fitur 2 sampai 6 di web dan mobile dikerjakan sekaligus mengikuti **Kontrak API** di bawah. Alif tidak perlu mengerjakan ulang; dia me-review.

Gambar alurnya (status pesanan, titik tunggu, dependensi fitur, pelacak 5 ke 6 langkah) ada di
`.docs/DIAGRAM_ALUR_BENGKEL.md`.

## Siapa mengerjakan apa

| Bagian | Orang | Folder |
|---|---|---|
| Backend Laravel dan panel admin web | **Alif** | `pmmauto-web` |
| Aplikasi mobile Flutter | **Ucil** | `pmmauto_mobile` |

Grafik di halaman Laporan web (revisi dosen 13 November) sudah dibuat; rinciannya di `.docs/TUGAS_LANJUTAN.md`.
Sejak 16 November dashboard admin ikut mendapat UI pergerakan data (blok Perlu Tindakan, kartu status baru, mini tren, panel grafik) dari **Alif**, tidak menambah layar grafik di aplikasi mobile.

Setelah satu fitur selesai, orang yang lain me-review sebelum lanjut ke fitur berikutnya.

## Kontrak API fitur 2 sampai 6

Nama di sini mengikat web dan mobile. Semua waktu dikirim ISO 8601 UTC dengan akhiran `Z`. Error memakai bentuk yang sudah ada: `{success: false, message, data: {kode, ...}}`.

**Status pesanan baru:** `siap_dicek` (antara `dikerjakan` dan `selesai`). Masuk `STATUS_AKTIF`, filter Berjalan, dan servis aktif di beranda.

**Field baru di `GET /api/v1/pesanan/{id}`**

| Field | Isi |
|---|---|
| `datang_at` | Waktu mobil datang (Mobil Datang, Mulai Kerjakan, atau Walk-in), null bila belum |
| `tidak_datang_at` | Waktu pesanan hangus karena tidak datang, null bila tidak |
| `batas_batal_at` | Batas pelanggan boleh membatalkan: jam mulai slot dikurangi 2 jam. Null bila pesanan tidak bisa dibatalkan dari aplikasi |
| `dapat_dibatalkan` | Sudah ada; sekarang juga true untuk `diterima` sebelum `batas_batal_at` |
| `siap_dicek_at` | Waktu masuk Siap Dicek terakhir, null bila belum |
| `servis_ulang` | Angka, berapa kali pelanggan menekan Masih Bermasalah |
| `batas_ambil_at` | `siap_dicek_at` + 3 hari, null bila belum Siap Dicek |
| `hari_inap` | Hari terlambat yang ditagih (mulai hari ke-4), 0 bila belum |
| `denda_inap` | Rupiah, sudah ikut `total_biaya` |
| `pesanan_asal` | `{id_pesanan, kode_pesanan}` untuk pesanan garansi, null bila bukan |
| `garansi_sampai` | Waktu pembayaran lunas + 14 hari, hanya untuk pesanan `selesai`, null bila belum lunas |
| `dapat_ajukan_garansi` | true bila `selesai`, bukan pesanan garansi, dan belum lewat `garansi_sampai` |

`GET /api/v1/pesanan` (ringkasan) menambah `id_pesanan_asal` (null bila bukan garansi) dan `mobil` (`{merk, tipe, plat_nomor}` dari salinan kendaraan pesanan, null bila tidak ada). `GET /api/v1/pesanan/{id}/nota` menambah `denda_inap`, `hari_inap`, dan `pesanan_asal`. Riwayat status memakai judul `Siap Dicek`, `Servis Ulang`, `Mobil Datang`, `Tidak Datang`.

**Endpoint baru**

| Method | Path | Isi |
|---|---|---|
| GET | `/api/v1/aturan` (publik) | `{batas_batal_menit: 120, batas_ambil_hari: 3, denda_inap_per_hari: 50000, garansi_hari: 14}` dari config |
| POST | `/api/v1/pesanan/{id}/cek-oke` | Siap Dicek ke Selesai. Balasan: detail pesanan |
| POST | `/api/v1/pesanan/{id}/cek-bermasalah` | Body `alasan` (wajib, 10 sampai 255 karakter, aturan karakter keluhan). Siap Dicek ke Dikerjakan, `servis_ulang` + 1. Balasan: detail pesanan |
| POST | `/api/v1/pesanan/{id}/garansi` | Body `keluhan`, `id_slot`. 201, bentuk sama dengan `POST /api/v1/pesanan` |

`GET /api/v1/profil` menambah `tidak_datang_30_hari` (angka), `diblokir_sampai` (null bila tidak diblokir), `jumlah_pesanan` (seluruh pesanan pelanggan), dan `jumlah_selesai` (pesanan berstatus selesai).

**Kode error baru (semua 422)**

| Kode | Kapan | Data tambahan |
|---|---|---|
| `BATAS_BATAL_LEWAT` | Batal kurang dari 2 jam sebelum slot | `batas_batal_at` |
| `BOOKING_DIBLOKIR` | Booking saat diblokir (garansi tidak diblokir) | `diblokir_sampai` |
| `STATUS_TIDAK_SESUAI` | cek-oke atau cek-bermasalah saat bukan `siap_dicek` | `status_saat_ini` |
| `GARANSI_TIDAK_BERLAKU` | Pesanan belum selesai/lunas, pesanan garansi, atau lewat 14 hari sejak lunas | `garansi_sampai` |

`MOBIL_SEDANG_DIPESAN` dan aturan slot yang sudah ada tetap berlaku untuk garansi.

**Notifikasi baru (judul):** `Pengingat Jadwal Servis` (H-1 dan 1 jam sebelum slot), `Pesanan Hangus` (tidak datang), `Booking Diblokir`, `Mobil Siap Dicek`, `Pengingat Ambil Mobil` (hari ke-1 dan ke-2), `Biaya Inap Berjalan` (hari ke-4, sekali).

## Aturan kerja

1. Tulis test dulu sampai gagal, baru tulis kodenya. `php artisan test --compact` dan `flutter test` harus lulus sebelum commit.
2. Satu fitur, satu commit (atau beberapa commit kecil). Jangan menggabung fitur.
3. Nama kolom dan endpoint di bawah ini masih usulan. Kalau Alif menggantinya, **perbarui dokumen ini dulu**, supaya mobile mengikuti nama yang sama.
4. Semua pesan untuk pelanggan dan admin ditulis dalam bahasa Indonesia yang jelas, tanpa istilah teknis.
5. Setiap fitur menambah baris di `.docs/EXCEPTION_FLOW_DAN_UI.md`.

## Urutan pengerjaan

Fitur saling bergantung, jadi kerjakan berurutan. Mobile bisa mulai setelah API fitur yang sama selesai di web.

| No | Fitur | Bergantung pada |
|---|---|---|
| 1 | Persetujuan estimasi awal | |
| 2 | Kedatangan mobil dan tidak datang otomatis | |
| 3 | Blokir pelanggan yang sering tidak datang | 2 |
| 4 | Siap Dicek dan servis ulang | 1 |
| 5 | Batas ambil mobil dan denda inap | 4 |
| 6 | Garansi servis 14 hari | 4 |

---

## 1. Persetujuan estimasi awal

**Masalahnya.** Jasa dan sparepart yang dipilih admin sebelum mobil dikerjakan langsung masuk tagihan. Pelanggan tidak pernah menyetujui estimasi awal. Di bengkel resmi, langkah ini namanya SPK: pelanggan setuju dulu, baru mekanik bekerja.

**Aturannya.**
- Setelah mobil datang dan diperiksa, admin memilih jasa dan sparepart. Semua item itu berstatus **menunggu persetujuan**.
- Pelanggan menyetujui atau menolak **per item** di aplikasi. Saat menolak, pelanggan boleh menulis alasan, tapi tidak wajib.
- Batas jawab estimasi awal **1 hari (24 jam)**. Pengingat dikirim sekali saat sisa 3 jam.
- Mulai Kerjakan hanya bisa ditekan kalau tidak ada item yang masih menunggu dan minimal 1 item disetujui. Mekanik mengerjakan **hanya item yang disetujui**.
- Kalau **semua item ditolak**, atau **tidak dijawab sampai batas**, pesanan otomatis **Dibatalkan** (bukan Selesai). Keterangannya: "Estimasi tidak dijawab sampai [jam], dibatalkan sistem. Mobil Anda bisa diambil di bengkel." **Tidak ada biaya pemeriksaan.**
- Item yang ditolak tetap tersimpan di pesanan, jadi admin bisa menawarkannya lagi nanti.
- Tambahan saat Dikerjakan tidak punya batas jawab (keputusan ucil 27 November). Bila pelanggan belum menjawab, admin menelepon lalu mencatat jawabannya di web.

**Tugas web (Alif)**
- [x] Item yang dicatat saat pesanan **Diterima** juga berstatus `menunggu`. Batasnya diambil dari config baru `persetujuan_estimasi_menit` (1440). Pakai `PersetujuanTambahanService` yang sudah ada.
- [x] Kolom baru `alasan_pelanggan` (nullable) di `tb_detail_layanan` dan `tb_detail_sparepart`.
- [x] Endpoint `.../tolak` menerima body `alasan` yang opsional.
- [x] Mulai Kerjakan ditolak dengan pesan jelas kalau masih ada item yang menunggu, atau kalau belum ada yang disetujui.
- [x] Command `persetujuan:kedaluwarsa` membatalkan pesanan Diterima yang tidak punya item disetujui dan tidak punya item yang masih menunggu.
- [x] Panel detail pesanan menampilkan status tiap item, batas jawab, dan alasan penolakan pelanggan.

**Tugas mobile (Ucil)**
- [x] Layar Persetujuan (desain 08) dipakai juga untuk estimasi awal: judul "Estimasi dari Bengkel", kartu "Hasil pemeriksaan bengkel", dan label "Sudah disetujui / Pekerjaan ini / Total bila disetujui". Aplikasi menganggap item menunggu saat pesanan **Diterima** sebagai estimasi awal (`PesananDetail.estimasiAwal`). (mobile `14 Nov`)
- [x] Dialog Tolak punya kolom alasan opsional, maksimal 255 karakter, dengan aturan karakter yang sama seperti keluhan. Aplikasi mengirim `{"alasan": "..."}` hanya kalau diisi. **Server belum menyimpannya** sampai kolom `alasan_pelanggan` dibuat.
- [x] Pelacak menampilkan "Perlu persetujuan Anda: estimasi 1 jasa dan 1 sparepart. Mekanik mulai setelah Anda menjawab." Batas jawab tampil per item dengan hari, misalnya "Jawab sebelum besok 12.54". Keadaan dibatalkan sistem memakai keterangan riwayat dari server, jadi **Alif wajib mengisi keterangan riwayat** saat membatalkan, contohnya "Estimasi tidak dijawab sampai 10.30, dibatalkan sistem. Mobil Anda bisa diambil di bengkel."

**Selesai bila:** Budi menolak busi lalu menyetujui tune up, admin menekan Mulai Kerjakan, dan tagihan hanya berisi tune up. Siti tidak menjawab selama 1 hari, lalu pesanannya otomatis Dibatalkan dengan keterangan yang benar.

---

## 2. Kedatangan mobil dan tidak datang otomatis

**Masalahnya.** Pesanan yang sudah Diterima tapi pelanggannya tidak muncul akan menggantung selamanya kalau admin lupa menekan Tidak Datang.

**Aturannya.**
- Admin menekan **Mobil Datang** saat mobil masuk. Mulai Kerjakan dan Jadikan Walk-in otomatis dianggap mobil sudah datang.
- Kalau slot sudah habis dan belum ada tanda datang, pesanan **otomatis Tidak Datang**: dibatalkan, kuota slot kembali, mekanik dilepas, dan pelanggan diberi notifikasi.
- Pengingat ke pelanggan dikirim **sehari sebelum** dan **1 jam sebelum** jam slot.
- Pelanggan bisa **membatalkan sendiri sampai 2 jam sebelum slot**. Sekarang pelanggan hanya bisa membatalkan selama pesanan Menunggu.

**Tugas web (Alif)**
- [x] Kolom `datang_at` di `tb_pesanan`, diisi oleh tombol Mobil Datang, Mulai Kerjakan, dan Walk-in.
- [x] Scheduler tiap 15 menit mencari pesanan Diterima yang slotnya sudah habis dan `datang_at` masih kosong, lalu memanggil `PesananService::tandaiTidakDatang` yang sudah ada.
- [x] Command pengingat H-1 dan 1 jam sebelum slot, masing-masing hanya sekali per pesanan.
- [x] `Pesanan::dapatDibatalkan()` mengizinkan pesanan Diterima sampai 2 jam sebelum slot.
- [x] Tombol Mobil Datang di detail pesanan dan di dashboard.

**Tugas mobile (Ucil)**
- [x] Tombol Batalkan muncul sampai 2 jam sebelum slot, dengan dialog konfirmasi.
- [x] Pelacak menampilkan "Mobil sudah di bengkel, [jam]" dan keadaan tidak datang.

**Selesai bila:** pesanan yang slotnya lewat tanpa tanda datang berubah menjadi Dibatalkan dengan sendirinya, dan pelanggan bisa membatalkan pesanan Diterima 3 jam sebelum slot, tapi tidak bisa 1 jam sebelum slot.

---

## 3. Blokir pelanggan yang sering tidak datang

**Aturannya.**
- **3 kali tidak datang dalam 30 hari** membuat pelanggan tidak bisa booking dari aplikasi selama **30 hari**.
- Yang dihitung hanya pesanan yang hangus tanpa kabar. Pembatalan sendiri, Walk-in, dan "Maafkan" dari admin tidak dihitung.
- Admin bisa menekan **Maafkan** di pesanan tidak datang (misalnya pelanggan menelepon dengan alasan), dan **Buka Blokir** di menu Pelanggan.
- Buka Blokir memaafkan semua tidak datang yang belum dimaafkan dalam 60 hari terakhir, sehingga blokir dan hitungannya terhapus tanpa menghapus riwayat.

**Tugas web (Alif)**
- [x] Kolom `tidak_datang_at` dan `dimaafkan_at` di `tb_pesanan`.
- [x] Booking dari API ditolak dengan kode `BOOKING_DIBLOKIR` (422), berikut tanggal blokir berakhir.
- [x] Label "2× tidak datang" atau "Diblokir sampai [tanggal]" di menu Pelanggan, plus tombol Maafkan dan Buka Blokir.

**Tugas mobile (Ucil)**
- [x] Form Pesan Servis menampilkan pesan blokir beserta tanggal berakhirnya.
- [x] Peringatan saat pelanggan sudah 2 kali tidak datang.

**Selesai bila:** pesanan tidak datang yang ketiga dalam 30 hari membuat booking ditolak dengan pesan yang jelas, dan setelah admin menekan Maafkan, pelanggan bisa booking lagi.

---

## 4. Siap Dicek dan servis ulang

**Masalahnya.** Kata dosen, "selesai" menurut mekanik belum tentu beres menurut pelanggan. Pelanggan harus bisa mencoba mobilnya dulu.

**Aturannya.**
- Tandai Selesai diganti menjadi **Siap Dicek** (status baru `siap_dicek`). Pelanggan mendapat notifikasi bahwa mobil siap dicoba.
- Setelah mencoba, **pelanggan di aplikasi atau admin di web** memilih salah satu:
  - **Mobil sudah oke**: status menjadi Selesai, lalu admin mencatat pembayaran.
  - **Masih bermasalah** (alasan wajib diisi): pesanan kembali ke Dikerjakan, admin memasang target selesai baru lewat jadwal ulang deadline yang sudah ada, dan jumlah servis ulang bertambah 1.
- Pembayaran tetap hanya bisa dicatat setelah Selesai.
- Kalau saat dicek ditemukan kerusakan **lain**, itu bukan servis ulang. Admin memakai jasa atau sparepart tambahan, yang harus disetujui pelanggan.
- Pelacak menjadi 6 langkah: Dipesan, Diterima, Dikerjakan, **Siap Dicek**, Selesai, Lunas.

**Tugas web (Alif)**
- [x] Status `siap_dicek` beserta perpindahannya: Dikerjakan ke Siap Dicek, Siap Dicek ke Selesai, dan Siap Dicek ke Dikerjakan.
- [x] Kolom `servis_ulang` (angka) di `tb_pesanan`. Riwayat status mencatat alasan servis ulang.
- [x] Tombol Mobil Sudah Oke dan Masih Bermasalah di panel.
- [x] `App\Support\PelacakPesanan` menjadi 6 langkah. Laporan dan filter status ikut mengenali status baru.
- [x] API: `POST pesanan/{id}/cek-oke` dan `POST pesanan/{id}/cek-bermasalah` (body `alasan`).

**Tugas mobile (Ucil)**
- [x] Kartu "Mobil siap dicek" dengan dua tombol itu. Tombol Masih Bermasalah meminta alasan.
- [x] `pelacak_pesanan.dart` menjadi 6 langkah. Label status, filter, dan warna mengenali `siap_dicek`.

**Selesai bila:** pelanggan menekan Masih Bermasalah, pesanan kembali ke Dikerjakan dengan target baru dan servis ulang = 1. Setelah itu pelanggan menekan Mobil Sudah Oke, statusnya Selesai, lalu Lunas.

---

## 5. Batas ambil mobil dan denda inap

**Aturannya.**
- Sejak Siap Dicek, pelanggan punya **3 hari** untuk datang mencoba dan mengambil mobil.
- Pengingat dikirim di hari ke-1 dan ke-2.
- Mulai **hari ke-4**, ada **denda inap per hari**. Angkanya belum ditentukan PMM, jadi sementara pakai config `DENDA_INAP_PER_HARI=50000` di `.env`.
- Denda masuk tagihan sebagai baris terpisah "Biaya inap N hari", dan berhenti dihitung saat pelanggan menyatakan oke.
- Aturan denda ini harus terlihat pelanggan **sebelum** booking, yaitu di layar konfirmasi.

**Tugas web (Alif)**
- [x] Kolom `denda_inap` di `tb_pesanan`. Scheduler harian menghitungnya, dan `total_biaya` ikut naik.
- [x] Label "Belum diambil, 2 hari terlambat" di daftar dan detail pesanan.
- [x] Nota dan API mengirim `denda_inap` dan `batas_ambil_at`.

**Tugas mobile (Ucil)**
- [x] Kartu Siap Dicek menampilkan batas ambil dan denda yang sudah berjalan.
- [x] Nota menampilkan baris biaya inap.
- [x] Layar konfirmasi booking menyebut aturan denda.

**Selesai bila:** pesanan yang Siap Dicek sejak 5 hari lalu punya denda 2 hari, terlihat di panel, aplikasi, dan nota.

---

## 6. Garansi servis 14 hari

**Aturannya.**
- Dalam **14 hari** setelah pembayaran lunas, pelanggan bisa **Ajukan Garansi** untuk **keluhan yang sama**. Admin juga bisa membuatnya dari web.
- Garansi membuat pesanan baru yang **terhubung ke pesanan asal**. Pelanggan memilih jadwal seperti booking biasa.
- Di pesanan garansi, **jasa gratis**, tapi **sparepart tetap dibayar** pelanggan.
- Lewat 14 hari, atau keluhannya berbeda, pelanggan memakai booking biasa.

**Tugas web (Alif)**
- [x] Kolom `id_pesanan_asal` di `tb_pesanan`. Validasi tanggal: maksimal 14 hari sejak pesanan asal Selesai.
- [x] Harga jasa di pesanan garansi otomatis Rp 0. Sparepart tetap pakai harga normal.
- [x] Label "Garansi dari PMM-..." di daftar, detail, dan nota.
- [x] API: `POST pesanan/{id}/garansi` (body `keluhan`, `id_slot`).

**Tugas mobile (Ucil)**
- [x] Tombol Ajukan Garansi di detail pesanan Selesai, dengan sisa hari garansi.
- [x] Form garansi memakai form Pesan Servis dengan keluhan dan jadwal.

**Selesai bila:** pesanan garansi untuk Budi hanya menagih sparepart, dan tombol Ajukan Garansi hilang pada hari ke-15.

---

## Setelah semua fitur selesai

Ucil menerapkan desain Pencil (`pmmauto_mobile/docs/desain_aplikasi.pen`) ke aplikasi, **satu layar per langkah**, dan setiap layar dicek di emulator: mulai dari 03 Beranda, lalu 04/07 Pesanan, 05/06 Pesan Servis, 10 sampai 12 (Mobil, Notifikasi, Profil), terakhir 01/02 Masuk dan Daftar.

Cakupan akhir: aplikasi mobile hanya untuk **pelanggan**; panel web untuk **admin dan pemilik** (keputusan ucil 14 November). Laporan pemilik cukup di web.
