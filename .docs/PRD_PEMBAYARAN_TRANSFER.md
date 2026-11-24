# PRD Pembayaran Transfer dengan Bukti

Ditulis 24 November 2026. Keputusan ucil 24 November: alur dari proposal dan flowchart awal
(`konsep_pemrograman.md`: upload bukti dari mobile, verifikasi admin) dibangun. Ini membatalkan
keputusan 29 Oktober 2026 "unggah bukti transfer tidak dibangun" (`status_implementasi.md` § 3.2).
**Web: Alif. Mobile: Ucil.** Dikerjakan setelah OTP (`PRD_VERIFIKASI_OTP_EMAIL.md`).

## 1. Alur

```mermaid
flowchart LR
  S[Selesai] --> P{Pelanggan pilih<br/>cara bayar}
  P -->|Tunai| K[Bayar di kasir] --> A1[Admin catat lunas] --> L[Lunas]
  P -->|Transfer| R[Tampil rekening<br/>dan total] --> U[Upload bukti]
  U --> M[Menunggu verifikasi]
  M -->|Admin terima| L
  M -->|Admin tolak + alasan| U
```

## 2. Yang sudah ada dan dipakai ulang

- `tb_pembayaran` sudah punya `status_bayar` (`menunggu`, `menunggu_verifikasi`, `lunas`, `ditolak`),
  `bukti_transfer`, `diverifikasi_oleh`, `catatan`. Kolom unik `id_pesanan`: satu pembayaran per pesanan.
- `tb_metode_bayar` punya `jenis` (`transfer`, `tunai`, `garansi`), `no_rekening`, `atas_nama`.
- Admin mencatat lunas langsung (`PembayaranController::store`) **tetap ada**, untuk tunai dan untuk
  transfer yang dicek admin dari mutasi tanpa bukti di aplikasi.
- Garansi dihitung dari `waktu_bayar` lunas (`PRD_REVISI_GARANSI.md` § 3.1).

## 3. Aturan

| # | Kasus | Aturan |
|---|---|---|
| 1 | Kapan bisa bayar | Hanya pesanan `selesai` yang belum lunas. Garansi Rp 0 tetap otomatis lunas, tanpa pilihan bayar |
| 2 | Pilih Tunai | Aplikasi hanya menampilkan "Bayar di kasir bengkel." Tidak ada request; admin mencatat seperti sekarang |
| 3 | Pilih Transfer | Aplikasi menampilkan semua metode `jenis=transfer` yang aktif: bank, nomor rekening (tombol salin), atas nama, dan **total yang harus ditransfer** |
| 4 | Jumlah | Bayar penuh sebesar `total_biaya` (keputusan lama: tidak ada bayar sebagian). Pelanggan tidak mengetik nominal |
| 5 | Bukti | Satu gambar JPG atau PNG, maksimal 5 MB, ditambah pilihan bank tujuan. Status menjadi `menunggu_verifikasi`, admin mendapat baris di panel Perlu Tindakan |
| 6 | Total berubah setelah bukti dikirim | Tidak bisa terjadi: pesanan sudah `selesai`, rincian terkunci |
| 7 | Admin terima | Status `lunas`, `waktu_bayar` = saat diterima, `diverifikasi_oleh` diisi, pelanggan dapat notifikasi "Pembayaran Diterima". Garansi mulai dari waktu ini |
| 8 | Admin tolak | Alasan wajib 10 sampai 255 karakter (contoh: "Nominal kurang Rp 50.000", "Bukti tidak terbaca"). Status `ditolak`, alasan tampil di aplikasi, pelanggan bisa upload ulang. Bukti lama diganti |
| 9 | Bukti dikirim dua kali | Selama `menunggu_verifikasi`, upload baru ditolak `PEMBAYARAN_SEDANG_DIVERIFIKASI` |
| 10 | Admin belum memverifikasi | Tidak ada keputusan otomatis (uang sungguhan tidak boleh diterima atau ditolak sistem). Setelah **2 jam kerja** baris di Perlu Tindakan menjadi merah "Bukti transfer belum diverifikasi". Pelanggan melihat "Menunggu verifikasi admin" |
| 11 | Pelanggan transfer tapi lalu bayar tunai | Admin tetap bisa mencatat lunas langsung; bukti yang menunggu dianggap selesai dan tercatat di riwayat |
| 12 | Denda inap | Tetap berjalan sampai mobil diambil seperti sekarang. Kalau denda bertambah, total berubah; bukti dengan nominal lama ditolak admin dengan alasan "Nominal kurang" |
| 13 | Akses file bukti | Disimpan di disk privat (`storage/app/private/bukti-transfer`), **bukan** folder publik. Dibuka lewat route yang memeriksa login: admin, pemilik, dan pelanggan pemilik pesanan saja |
| 14 | Pemilik | Bisa melihat bukti, tidak bisa terima atau tolak |
| 15 | Laporan | Pendapatan tetap dari pembayaran `lunas` menurut `waktu_bayar`; yang menunggu verifikasi tidak dihitung |

## 4. Kontrak API dan data

### Data

Tidak ada tabel baru. Tambahan kolom di `tb_pembayaran`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `alasan_tolak` | string 255 nullable | alasan admin menolak bukti |
| `bukti_dikirim_at` | timestamp nullable | untuk batas 2 jam kerja |

### Endpoint aplikasi

| Method | Endpoint | Body | Keterangan |
|---|---|---|---|
| GET | `/api/v1/metode-bayar` | — | metode transfer aktif: `id_metode`, `nama_metode`, `no_rekening`, `atas_nama` |
| POST | `/api/v1/pesanan/{id}/bukti-transfer` | multipart: `id_metode`, `bukti` (file) | 200 `status_bayar: menunggu_verifikasi` |
| GET | `/api/v1/pesanan/{id}/bukti-transfer` | — | file gambar, hanya milik sendiri |

Detail pesanan dan nota menambah di objek `pembayaran`: `status_bayar` (4 nilai), `alasan_tolak`,
`bukti_dikirim_at`, `ada_bukti` (boolean).

### Endpoint web (admin)

| Method | Endpoint | Keterangan |
|---|---|---|
| PATCH | `/admin/pesanan/{pesanan}/pembayaran/terima` | hanya admin |
| PATCH | `/admin/pesanan/{pesanan}/pembayaran/tolak` | body `alasan`, hanya admin |
| GET | `/admin/pesanan/{pesanan}/pembayaran/bukti` | admin dan pemilik |

### Kode error baru

| Kode | HTTP | Kapan |
|---|---|---|
| `PEMBAYARAN_BELUM_BISA` | 422 | pesanan belum selesai atau sudah lunas |
| `PEMBAYARAN_SEDANG_DIVERIFIKASI` | 422 | bukti sebelumnya belum diputuskan |
| `BUKTI_TIDAK_VALID` | 422 | bukan JPG/PNG atau lebih dari 5 MB (per kolom `bukti`) |
| `METODE_TIDAK_VALID` | 422 | metode bukan transfer atau tidak aktif |

Notifikasi baru (judul): `Bukti Transfer Diterima Admin` tidak dikirim ke pelanggan; pelanggan
menerima `Pembayaran Diterima` dan `Bukti Transfer Ditolak`.

## 5. Tugas web (Alif)

- [ ] Migration kolom `alasan_tolak` dan `bukti_dikirim_at`.
- [ ] `MetodeBayar`: endpoint daftar metode transfer aktif.
- [ ] Upload bukti: validasi file dan status, simpan di disk privat dengan nama acak, riwayat status
      "Bukti Transfer Dikirim", notifikasi untuk admin di Perlu Tindakan.
- [ ] Detail pesanan web: kartu "Bukti transfer" dengan gambar, bank, total, waktu kirim, tombol
      Terima dan Tolak (dialog alasan). Pemilik hanya melihat.
- [ ] Route file bukti dengan pemeriksaan akses (§ 3.13).
- [ ] Perlu Tindakan: baris bukti menunggu, merah setelah 2 jam kerja.
- [ ] Catat lunas langsung tetap jalan saat ada bukti menunggu (§ 3.11).
- [ ] Field API § 4 di detail dan nota, `konsep_api.md`, `API.md`.
- [ ] Test: upload valid, file salah, upload ganda, pesanan orang lain 403, terima, tolak tanpa alasan,
      tolak lalu upload ulang, pemilik tidak bisa memutuskan, file tidak bisa dibuka tanpa login,
      laporan tidak menghitung yang menunggu.

## 6. Tugas mobile (Ucil)

- [ ] Kartu "Pembayaran" di detail pesanan Selesai yang belum lunas: pilihan **Tunai** atau **Transfer**.
- [ ] Transfer: kartu rekening (bank, nomor dengan tombol salin, atas nama), total, tombol
      "Upload bukti transfer" (ambil dari galeri lewat `image_picker`, paket baru).
- [ ] Status di pelacak dan kartu: Menunggu verifikasi, Ditolak dengan alasan dan tombol Upload ulang,
      Lunas.
- [ ] Pesan error § 4 satu baris; ukuran file dicek di aplikasi sebelum dikirim.
- [ ] Nota menampilkan metode Transfer setelah lunas (sudah ada).
- [ ] Test model, repository (multipart), dan widget untuk keempat status.

## 7. Exception flow

| Skenario | Perilaku sistem | Status |
|---|---|---|
| File bukan gambar atau lebih dari 5 MB | Ditolak di aplikasi dan di server `BUKTI_TIDAK_VALID` | rencana |
| Upload saat pesanan belum selesai atau sudah lunas | `PEMBAYARAN_BELUM_BISA` | rencana |
| Upload dua kali sebelum diputuskan | `PEMBAYARAN_SEDANG_DIVERIFIKASI` | rencana |
| Nominal kurang atau bukti palsu | Admin tolak dengan alasan; pelanggan upload ulang | rencana |
| Admin lupa memverifikasi | Merah di Perlu Tindakan setelah 2 jam kerja; tidak ada keputusan otomatis | rencana |
| Dua admin menekan Terima dan Tolak bersamaan | Baris dikunci; yang kedua ditolak karena status sudah berubah | rencana |
| Orang lain membuka file bukti | 403 / redirect login | rencana |
| Pelanggan pindah ke tunai | Admin catat lunas langsung, bukti tersimpan di riwayat | rencana |
| Koneksi putus saat upload | Pesan koneksi satu baris, status tidak berubah, bisa kirim lagi | rencana |

## 8. Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Rekening bengkel | 1 sampai 3 | Kartu dengan tombol salin | Sedikit, semua langsung terlihat |
| Bukti transfer | 1 per pesanan | Satu gambar, buka penuh saat diketuk | Satu pesanan satu pembayaran |
| Bukti menunggu (admin) | 0 sampai 10 per hari | Baris di Perlu Tindakan, tautan ke detail | Admin tidak perlu halaman baru |

## 9. Yang perlu diputuskan ucil

1. **Rekening:** tetap BRI seperti seeder sekarang, atau diganti BCA? (ucil menyebut BCA 24 November.)
2. **Batas verifikasi:** 2 jam kerja sebelum ditandai merah, atau lain?
3. **Riwayat bukti yang ditolak:** cukup alasan terakhir (usulan), atau simpan semua bukti lama?

## 10. Selesai bila

- Budi memilih Transfer, menyalin rekening, upload bukti, admin menerima, aplikasi Lunas dan garansi mulai.
- Bukti ditolak dengan alasan tampil di aplikasi dan bisa diunggah ulang.
- Tunai tetap jalan seperti sekarang.
- Test web dan mobile lulus, `EXCEPTION_FLOW_DAN_UI.md` dan `SKRIP_DEMO.md` diperbarui, dicek di emulator dan browser.
