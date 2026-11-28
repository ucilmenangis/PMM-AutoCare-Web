# PRD Revisi Flow Akhir Servis (revisi dosen 17 November 2026)

Ditulis 18 November 2026. Keputusan ucil 17 dan 18 November. **Web: Alif. Mobile: Ucil.**
Dibangun di atas fitur 4 "Siap Dicek dan servis ulang" (branch `feat/alur-bengkel-web`, PR #1). PR #1 harus di-merge
lebih dulu, atau PRD ini dikerjakan di branch yang sama.

## 1. Masalah

Kata dosen: setelah mekanik selesai, mobil harus **dites mekanik dulu**, baru dites pelanggan. Pembayaran hanya setelah
keduanya setuju tidak ada masalah. Lalu apa yang terjadi kalau pelanggan masih merasa ada masalah, dan kalau setelah
diperbaiki ulang pelanggan memilih berhenti?

Di bengkel nyata urutannya memang begitu: perbaikan dan uji oleh mekanik, final inspection, baru serah terima
([MotorPlus/AHASS](https://www.motorplus-online.com/read/253776061/biar-tidak-tertipu-bengkel-curang-berikut-sop-servis-motor-bengkel-resmi?page=all),
[Nissan](https://nissan.co.id/why-choose-us/service-process.html)).

## 2. Alur

```mermaid
flowchart LR
  K[Dikerjakan] --> T[Tes mekanik]
  T -->|gagal| K
  T -->|lulus| S[Siap Dicek]
  S -->|Mobil sudah oke| D[Selesai] --> L[Lunas]
  S -->|Masih bermasalah| P[Periksa ulang di Dikerjakan]
  P -->|perlu jasa/part| A[Persetujuan pelanggan] --> K
  P -->|tanpa biaya baru| K
  S -->|Berhenti dan ambil mobil| C[Selesai dengan Catatan] --> L
```

Tidak ada status baru. Pelacak tetap 6 langkah (Dipesan, Diterima, Dikerjakan, Siap Dicek, Selesai, Lunas).

## 3. Aturan

### 3.1 Tes mekanik sebelum Siap Dicek
- Tombol **Siap Dicek** di web membuka form tes. Tanpa form lengkap, status tidak bisa pindah.
- Isi form:
  - Mekanik penguji (bawaan: penanggung jawab).
  - Centang wajib: **Keluhan awal sudah tidak muncul** (teks keluhan pelanggan tampil di sampingnya),
    **Uji jalan sudah dilakukan**, **Cek keselamatan: rem, lampu, ban dan baut roda, tidak ada kebocoran**.
  - Catatan hasil tes, wajib, 10 sampai 255 karakter. Contoh: "AC dingin setelah 15 menit jalan."
- Kalau tes gagal, admin tidak menekan Siap Dicek; mekanik lanjut bekerja. Tidak ada catatan "tes gagal".
- Setiap tes disimpan (satu baris per putaran), jadi tes ulang setelah servis ulang ikut tercatat.
- Notifikasi Siap Dicek ke pelanggan menyebut hasil tes: "Mobil sudah dites mekanik Hendra. Silakan coba mobil Anda."

### 3.2 Pelanggan bilang masih bermasalah
- Tetap seperti fitur 4: alasan wajib, kembali ke Dikerjakan, servis ulang +1, admin pasang target baru.
- Mekanik **memeriksa ulang dulu** untuk mencari akar masalah. Ini terjadi di dalam Dikerjakan, bukan status baru.
- Biaya hasil pemeriksaan ulang:

| Hasil | Jasa | Part | Persetujuan pelanggan |
|---|---|---|---|
| Bengkel salah diagnosa, part yang benar lain | Gratis | Dibayar | Wajib untuk part |
| Pekerjaan bengkel salah, atau part cacat | Gratis | Gratis (ditanggung bengkel, alasan wajib) | Tidak perlu |
| Kerusakan lain yang tidak berhubungan | Dibayar | Dibayar | Wajib (jasa/sparepart tambahan biasa) |

- Aturan bawaan saat `servis_ulang > 0`: **jasa yang ditambahkan otomatis Rp 0**, part dibayar. Admin boleh
  menandai part **Ditanggung bengkel** (alasan wajib); item seperti itu Rp 0 dan tidak perlu persetujuan.
  Untuk kerusakan lain yang tidak berhubungan, admin memilih "Kerusakan lain" sehingga jasa ditagih normal.
- Aturan ini sama dengan garansi 14 hari (jasa gratis, part dibayar).
- Biaya baru tidak pernah masuk tagihan tanpa persetujuan pelanggan.

### 3.3 Peringatan servis ulang berulang
- Saat `servis_ulang >= 2`: detail pesanan web menampilkan peringatan satu baris
  "Servis ulang ke-2. Tawarkan pelanggan berhenti dan ambil mobil.", dan panel Perlu Tindakan dashboard mendapat
  baris "Servis ulang 2 kali atau lebih".
- Tidak ada batas otomatis; pelanggan tetap boleh minta perbaikan lagi.
### 3.4 Berhenti dan ambil mobil (Selesai dengan Catatan)
- Boleh saat status **Siap Dicek** dan `servis_ulang >= 1`.
- Bisa ditekan **pelanggan di aplikasi** atau **admin di web** (kalau admin lupa, pelanggan tetap bisa). Alasan wajib,
  10 sampai 255 karakter.
- Hasil: status `selesai`, kolom `selesai_dengan_catatan = true`, `catatan_selesai` = alasan. Label di semua tempat:
  **Selesai dengan Catatan**.
- Tagihan: part yang sudah terpasang tetap dibayar; **jasa untuk keluhan yang belum beres tidak ditagih**. Sebelum
  mencatat pembayaran, admin wajib meninjau tagihan dan menandai jasa itu Ditanggung bengkel. Form pembayaran
  menampilkan pengingat satu baris dan tombol Catat Pembayaran baru aktif setelah centang "Tagihan sudah ditinjau".
- Nota menampilkan catatan itu. Garansi **tidak berlaku** untuk pesanan Selesai dengan Catatan (keluhannya memang
  belum pernah beres); tombol Ajukan Garansi tidak muncul.
- Batas ambil 3 hari dan denda inap tetap berlaku mulai saat itu, sama seperti Selesai biasa.

## 4. Kontrak API dan data (web membuat, mobile memakai)

**Data baru**
- Tabel `tb_tes_akhir`: `id_tes`, `id_pesanan`, `id_mekanik`, `putaran` (nilai `servis_ulang` saat tes),
  `keluhan_teratasi`, `uji_jalan`, `cek_keselamatan` (boolean), `catatan`, `dicatat_oleh`, `waktu`.
- `tb_pesanan`: `selesai_dengan_catatan` (boolean, default false), `catatan_selesai` (string 255, nullable).
- `tb_detail_layanan` dan `tb_detail_sparepart`: `ditanggung_bengkel` (boolean, default false),
  `alasan_ditanggung` (string 255, nullable).

**`GET /api/v1/pesanan/{id}`** menambah:

```json
{
  "servis_ulang": 1,
  "selesai_dengan_catatan": false,
  "catatan_selesai": null,
  "dapat_berhenti": true,
  "tes_akhir": {
    "mekanik": "Hendra Gunawan",
    "catatan": "AC dingin setelah 15 menit jalan.",
    "waktu": "2026-11-18T07:20:00Z"
  }
}
```

`tes_akhir` = tes terakhir, `null` kalau belum ada. Tiap item di `detail_layanan` dan `detail_sparepart` menambah
`ditanggung_bengkel` (boolean). Ringkasan pesanan dan dashboard mengirim `selesai_dengan_catatan`. Nota mengirim
`selesai_dengan_catatan` dan `catatan_selesai`.

**`POST /api/v1/pesanan/{id}/berhenti`**, body `{"alasan": "..."}`.
- 200: pesanan Selesai dengan Catatan.
- 422 `BERHENTI_TIDAK_BOLEH`: "Berhenti hanya bisa setelah perbaikan ulang dan saat mobil siap dicek."
- 422 validasi `alasan` (wajib, 10–255, teks aman), 403 bukan pemilik, 404 tidak ada.

**Riwayat status** (`jenis_peristiwa`, judul): `tes_akhir` "Dites Mekanik", `berhenti` "Selesai dengan Catatan".
Notifikasi baru: "Mobil Sudah Dites" (bersama Siap Dicek).

## 5. Tugas web (Alif)

- [x] Migration tiga perubahan data di bagian 4, model, dan relasi `Pesanan::tesAkhir()`
      (`2026_11_16_000003`, `2026_11_18_115253`, `2026_11_18_115254`).
- [x] Form tes di tombol Siap Dicek (modal), validasi server, simpan `tb_tes_akhir`, riwayat dan notifikasi.
- [x] Servis ulang: jasa baru otomatis Rp 0, pilihan "Kerusakan lain", tanda Ditanggung bengkel dengan alasan,
      item Rp 0 tidak butuh persetujuan (`JasaTambahanController`, `form-jasa-tambahan`).
- [x] Peringatan `servis_ulang >= 2` di detail dan baris baru di panel Perlu Tindakan
      (`DashboardController`, filter `servis_ulang` di daftar pesanan).
- [x] Tombol Berhenti dan ambil mobil di detail (Siap Dicek, servis ulang >= 1), endpoint API berhenti
      (`modal-berhenti`, `PesananStatusController::berhenti`, rute `pesanan.berhenti`).
- [x] Label Selesai dengan Catatan di tabel, detail, pelacak, nota, laporan; garansi ditolak untuknya
      (`NotaController`, `ringkasan-laporan`).
- [x] Form pembayaran: pengingat tinjau tagihan dan centang wajib bila Selesai dengan Catatan
      (`PembayaranController::$wajibTinjau`, `tagihan_ditinjau` di `detail-rincian-biaya`).
- [x] Field API bagian 4, `konsep_api.md`, `API.md`.
- [ ] Test khusus aturan baru belum lengkap: jasa servis ulang Rp 0, ditanggung bengkel tanpa alasan,
      berhenti oleh pelanggan lain, garansi untuk Selesai dengan Catatan, dan pembayaran tanpa centang tinjau.
      Lima test lama yang dulu gagal sudah disesuaikan (hijau).

**Hasil cek 20 November (commit Alif `14d54ab`).** Dicek lewat API dan browser dengan database demo:

- [x] Form tes Siap Dicek: form kosong ditolak per kolom; isi lengkap tersimpan dengan `putaran` yang benar.
- [x] Berhenti: sebelum servis ulang ditolak `BERHENTI_TIDAK_BOLEH`; tanpa alasan ditolak; berhasil menjadi
      Selesai dengan Catatan, garansi tidak berlaku.
- [x] Field API (`tes_akhir`, `dapat_berhenti`, `selesai_dengan_catatan`, `catatan_selesai`, `ditanggung_bengkel`)
      sama persis dengan yang dibaca aplikasi, termasuk di daftar, dashboard, dan nota.
- [x] **5 test lama** yang dulu gagal sudah disesuaikan dengan aturan form tes lewat `tesAkhir()` di
      `tests/TestCase.php`; `php artisan test --compact` hijau (545 test, 28 November).
- [ ] Test khusus aturan baru belum ditulis: lihat poin test di §5.
- [ ] Belum dicek visual: peringatan servis ulang ke-2, form pembayaran Selesai dengan Catatan, label di laporan.
      Kode sudah ada; bukti layar belum diambil.

## 6. Tugas mobile (Ucil)

- [x] Model: `servis_ulang`, `selesai_dengan_catatan`, `catatan_selesai`, `dapat_berhenti`, `tes_akhir`,
      `ditanggung_bengkel`.
- [x] Kartu Siap Dicek menampilkan hasil tes satu baris ("Dites Hendra, 14.20: AC dingin setelah 15 menit jalan.").
- [x] Tombol **Berhenti dan ambil mobil** di kartu Siap Dicek bila `dapat_berhenti`, dialog konfirmasi dengan alasan
      wajib, panggil `POST berhenti`, tangani 422 dengan pesan server.
- [x] Label dan pelacak: Selesai dengan Catatan beserta catatannya; detail, daftar, Beranda, nota, PDF.
- [x] Item ditanggung bengkel tampil "Ditanggung bengkel" Rp 0 di rincian, persetujuan, dan nota.
- [x] Tombol Ajukan Garansi tidak muncul untuk Selesai dengan Catatan.
- [x] Widget dan model test untuk semua di atas (`flow_akhir_garansi_test.dart`, 19 November).
- [x] Cek emulator 21 November (APK rilis, DB demo, akun Agus): hasil tes di kartu Siap Dicek, alasan kosong ditolak,
      Berhenti mengubah status jadi Selesai dengan Catatan di pelacak, detail, daftar, Beranda, dan nota.

## 7. Exception flow

| Skenario | Perilaku sistem |
|---|---|
| Admin menekan Siap Dicek tanpa mengisi tes | Ditolak, kolom yang kurang disebut |
| Pelanggan bilang masih bermasalah tanpa alasan | Ditolak, alasan wajib |
| Servis ulang butuh part | Part masuk persetujuan; tidak masuk tagihan sampai disetujui |
| Part rusak karena bengkel | Ditanggung bengkel, Rp 0, alasan wajib, tanpa persetujuan |
| Servis ulang ke-2 | Peringatan di detail dan dashboard |
| Pelanggan berhenti sebelum pernah servis ulang | Tombol tidak tampil, server menolak `BERHENTI_TIDAK_BOLEH` |
| Admin lupa mencatat berhenti | Pelanggan menekan sendiri dari aplikasi |
| Pelanggan dan admin menekan bersamaan | Baris pesanan dikunci; yang kedua mendapat status sudah berubah |
| Ajukan garansi untuk Selesai dengan Catatan | Tombol tidak tampil, server menolak |
| Mobil tidak diambil setelah berhenti | Pengingat dan denda inap seperti Selesai biasa |

## 8. Selesai bila

- Siap Dicek tidak bisa tanpa tes; hasil tes terlihat di web dan aplikasi.
- Contoh demo: Budi menekan Masih bermasalah, admin menambah part baru (pelanggan menyetujui) dengan jasa Rp 0, tes
  ulang, Siap Dicek lagi. Kedua kali Budi menekan Berhenti dan ambil mobil, status Selesai dengan Catatan, admin
  meninjau tagihan, Lunas.
- Test web dan mobile lulus, `EXCEPTION_FLOW_DAN_UI.md` dan `SKRIP_DEMO.md` diperbarui.
