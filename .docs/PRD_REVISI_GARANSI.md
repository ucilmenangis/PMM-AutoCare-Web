# PRD Revisi Garansi Servis 14 Hari

Ditulis 19 November 2026. Keputusan ucil 19 November. **Web: Alif. Mobile: Ucil.**
Dibangun di atas fitur 6 "Garansi servis 14 hari" (branch `feat/alur-bengkel-web`, PR #1) dan
`PRD_REVISI_FLOW_AKHIR_SERVIS.md` (ditanggung bengkel, Selesai dengan Catatan).

## 1. Alur

```mermaid
flowchart LR
  S[Selesai] --> P[Lunas atau mobil diambil<br/>garansi mulai]
  P --> W{Dalam 14 hari<br/>keluhan sama?}
  W -->|ya| A[Ajukan Garansi]
  A --> G[Pesanan garansi<br/>terhubung ke asal]
  G --> C{Pemeriksaan}
  C -->|keluhan sama| J[Jasa Rp 0, part dibayar]
  C -->|bukan garansi| N[Jasa ditagih normal<br/>setelah disetujui]
  W -->|lewat 14 hari / keluhan lain| B[Booking biasa]
```

## 2. Aturan yang tetap

- 14 hari, hanya keluhan yang sama, jasa Rp 0, part dibayar setelah disetujui.
- Satu pesanan asal hanya punya satu garansi **yang aktif atau selesai**. Pesanan garansi tidak bisa digaransi lagi;
  kalau perbaikannya gagal, pakai servis ulang dan Siap Dicek di pesanan garansi itu sendiri.
- Selesai dengan Catatan tidak mendapat garansi.
- Yang dicek tanggal pengajuan, bukan tanggal datang (lapor hari ke-13, datang hari ke-16 tetap garansi).
- Mobil dengan pesanan aktif lain ditolak `MOBIL_SEDANG_DIPESAN`.
- Denda inap tetap berlaku untuk pesanan garansi.

## 3. Aturan baru (keputusan 19 November)

| # | Kasus | Aturan |
|---|---|---|
| 1 | Mobil diambil telat | Garansi dihitung dari **pembayaran lunas** (`tb_pembayaran.waktu_bayar`), bukan dari Selesai. Belum lunas berarti garansi belum mulai dan tombol belum tampil |
| 2 | Keluhan ternyata beda, atau kerusakan karena pemakaian atau kecelakaan | Saat pemeriksaan, admin menekan **Bukan Garansi** dengan alasan wajib (10–255 karakter). Jasa di pesanan itu ditagih harga normal dan **wajib disetujui pelanggan** lewat persetujuan per item. Label garansi diganti "Bukan garansi: alasan" di detail, aplikasi, dan nota. Pelanggan mendapat notifikasi |
| 3 | Pelanggan tidak datang di jadwal garansi | Pesanan garansi hangus seperti biasa, tapi **garansi tidak dianggap terpakai**: pelanggan boleh mengajukan lagi selama 14 hari belum habis. Pesanan asal hanya terkunci oleh garansi berstatus menunggu, diterima, dikerjakan, siap dicek, atau selesai |
| 4 | Pelanggan sedang diblokir (3 kali tidak datang) | **Garansi tetap boleh**. Blokir hanya berlaku untuk booking biasa. Tidak datang di jadwal garansi tetap dihitung untuk blokir |
| 5 | Tagihan garansi Rp 0 | Saat pesanan garansi Selesai dengan total Rp 0, sistem otomatis mencatat pembayaran lunas Rp 0 (metode "Garansi"), tanpa tombol Catat Pembayaran |

Penyalahgunaan (admin memakai garansi sebagai diskon): setiap garansi dan setiap Bukan Garansi tercatat di riwayat
dengan nama admin, dan jumlah garansi per periode tampil di halaman Laporan.

## 4. Kontrak API dan data

**Data**
- `tb_pesanan`: `bukan_garansi` (boolean, default false), `alasan_bukan_garansi` (string 255, nullable).
- Metode bayar baru `Garansi` (seeder `MetodeBayarSeeder`), hanya dipakai sistem.

**`GET /api/v1/pesanan/{id}`**
- `garansi_sampai`: dihitung dari `waktu_bayar` lunas + 14 hari; `null` bila belum lunas.
- `dapat_ajukan_garansi`: false bila belum lunas, lewat batas, Selesai dengan Catatan, pesanan garansi, atau sudah
  ada garansi aktif/selesai.
- Pesanan garansi menambah `bukan_garansi` dan `alasan_bukan_garansi`.
- Tambahan 19 November: ringkasan pesanan (`GET /api/v1/pesanan`), riwayat dashboard (`GET /api/v1/dashboard`),
  dan nota (`GET /api/v1/pesanan/{id}/nota`) juga mengirim `bukan_garansi` dan `alasan_bukan_garansi`, supaya
  aplikasi bisa menampilkan label "Bukan garansi" di daftar, Beranda, dan nota.

**`POST /api/v1/pesanan/{id}/garansi`** (body `keluhan`, `id_slot`)
- Tidak lagi ditolak oleh blokir (`BOOKING_DIBLOKIR`).
- 422 `GARANSI_TIDAK_BERLAKU` dengan pesan satu baris sesuai alasan: "Garansi berlaku setelah pesanan lunas.",
  "Garansi berakhir 3 Des.", "Garansi untuk pesanan ini sudah diajukan (PMM-...).",
  "Pesanan selesai dengan catatan tidak mendapat garansi."

**Riwayat dan notifikasi**: `jenis_peristiwa` `bukan_garansi`, judul "Bukan Garansi", keterangan = alasan.

## 5. Tugas web (Alif)

- [x] `garansiSampai()` dari pembayaran lunas; ubah `dapatAjukanGaransi()` dan pesan error.
- [x] Hanya garansi berstatus aktif atau selesai yang mengunci pesanan asal (hangus dan dibatalkan tidak).
- [x] `BookingService`: lewati cek blokir untuk pesanan garansi.
- [x] Tombol **Bukan Garansi** di detail pesanan garansi (status diterima atau dikerjakan) dengan alasan wajib: jasa
      dihitung ulang ke harga master, item jasa kembali menunggu persetujuan, riwayat dan notifikasi.
- [x] Pesanan garansi Selesai dengan total Rp 0 otomatis lunas metode Garansi.
- [x] Jumlah garansi dan Bukan Garansi per periode di Laporan.
- [x] Field API bagian 4 (termasuk `bukan_garansi` di ringkasan, dashboard, dan nota), `konsep_api.md`, `API.md`.
- [x] Test: garansi dihitung dari tanggal bayar; belum lunas ditolak; hari ke-15 setelah bayar ditolak; garansi
      hangus boleh diajukan lagi; pelanggan diblokir boleh garansi; Bukan Garansi tanpa alasan ditolak; Bukan Garansi
      membuat jasa menunggu persetujuan dengan harga normal; total Rp 0 otomatis lunas.

**Hasil cek 22 November (commit Alif `239c5ce`).** Migration jalan; `php artisan test --compact` 487 dari 496
lulus. Yang gagal:

- [x] Garansi, test lama sekarang memakai fixture pembayaran lunas (28 November).
- [x] Test flow akhir servis mengirim form tes mekanik saat Siap Dicek (helper `tesAkhir()` di `tests/TestCase.php`, 28 November).
- [ ] Dua commit dibuat langsung di server (22 Nov 06:10, author `root`: filter status seperti tombol, kartu
      ringkasan slot) belum di-push. Push dulu dari server atau pindahkan ke laptop sebelum deploy berikutnya.

## 6. Tugas mobile (Ucil)

- [x] Sisa hari garansi dari `garansi_sampai` baru; belum lunas tidak menampilkan tombol (server mengirim `null`).
- [x] Banner blokir tidak menghalangi form garansi.
- [x] Label "Bukan garansi: alasan" di detail; item jasa muncul di layar persetujuan lewat alur yang sudah ada.
- [x] Label "Bukan garansi" di daftar, Beranda, dan nota (field `bukan_garansi` sudah dikirim server).
- [x] Garansi lunas Rp 0 tampil metode "Garansi" di nota (memakai metode dari server).
- [x] Test model dan widget (`flow_akhir_garansi_test.dart`, 19 November).
- [x] Cek emulator dan browser 28 November (DB demo lokal, bukti di `EXCEPTION_FLOW_DAN_UI.md` bagian 3).

**Perubahan 28 November (hasil tes visual).**

- Jasa di pesanan garansi (Rp 0) langsung disetujui, sama seperti servis ulang. Sebelumnya pelanggan diminta
  menyetujui "Tune Up Mesin Rp 0" dengan batas jawab sehari, dan bila tidak dijawab pesanan garansi ikut dibatalkan.
  Setelah Bukan Garansi, jasa tetap ditagih harga normal dan menunggu persetujuan.
- Detail pesanan mengirim `alasan_garansi`: kalimat satu baris kenapa tombol garansi tidak ada (sudah diajukan,
  mobil sedang dalam pesanan lain, berakhir). Aplikasi menampilkannya menggantikan "Belum bisa diajukan sekarang."
  Aturan pesannya pindah dari `BookingService` ke `Pesanan::alasanGaransi()`, jadi API dan aplikasi memakai kalimat yang sama.

## 7. Exception flow

| Skenario | Perilaku sistem |
|---|---|
| Ajukan garansi sebelum lunas | Tombol tidak tampil, server menolak "Garansi berlaku setelah pesanan lunas." |
| Ajukan hari ke-15 setelah lunas | Ditolak dengan tanggal berakhirnya |
| Lapor hari ke-13, slot kosong hari ke-16 | Diterima, yang dicek tanggal pengajuan |
| Tidak datang di jadwal garansi | Hangus, boleh mengajukan lagi selama 14 hari belum habis; tetap dihitung untuk blokir |
| Pelanggan diblokir | Garansi tetap bisa, booking biasa tetap diblokir |
| Keluhan beda atau rusak karena pemakaian | Admin Bukan Garansi dengan alasan, jasa normal menunggu persetujuan |
| Perbaikan garansi gagal lagi | Servis ulang di pesanan garansi yang sama, bukan garansi baru |
| Part cacat pabrik | Admin tandai Ditanggung bengkel (PRD flow akhir servis) |
| Total garansi Rp 0 | Lunas otomatis metode Garansi |
| Mobil garansi tidak diambil | Denda inap berlaku |

## 8. Selesai bila

- Budi lunas 10 Nov: tombol garansi tampil sampai 24 Nov, hilang 25 Nov.
- Budi tidak datang di jadwal garansi, lalu mengajukan lagi dan berhasil.
- Admin menekan Bukan Garansi, jasa muncul menunggu persetujuan di aplikasi Budi dengan harga normal.
- Garansi tanpa part selesai langsung Lunas Rp 0.
- Test web dan mobile lulus, `EXCEPTION_FLOW_DAN_UI.md` dan `SKRIP_DEMO.md` diperbarui.
