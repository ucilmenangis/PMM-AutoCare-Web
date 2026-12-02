# PRD ERD Fitur Pemasok

Ditulis 3 Desember 2026. Web: Alif. Mobile: tidak berubah. Dokumen ini **hanya membahas fitur
pemasok** dan tabel yang langsung terlibat; tabel lain di luar fitur tidak dibahas.

## 1. Ruang lingkup

Fitur pemasok mencakup empat tabel:

| Tabel | Peran |
|---|---|
| `tb_pemasok` | Master pemasok: bengkel atau toko tempat sparepart dibeli |
| `tb_pembelian` | Nota pembelian ke satu pemasok |
| `tb_pembelian_detail` | Item pada nota, merujuk sparepart |
| `tb_gerakan_stok` | Kartu stok; pembelian tercatat sebagai stok masuk |

`tb_sparepart` dan `tb_user` disebut hanya sebagai kunci tamu (barang yang dibeli dan admin yang
mencatat), bukan objek utama dokumen ini.

## 2. ERD fokus

```mermaid
erDiagram
    tb_pemasok ||--o{ tb_pembelian : "1 pemasok, 0..N nota"
    tb_pembelian ||--o{ tb_pembelian_detail : "1 nota, 1..N item"
    tb_sparepart ||--o{ tb_pembelian_detail : "1 sparepart, 0..N baris nota"
    tb_sparepart ||--o{ tb_gerakan_stok : "1 sparepart, 0..N gerakan"
    tb_user |o--o{ tb_pembelian : "dicatat_oleh"
    tb_user |o--o{ tb_gerakan_stok : "dicatat_oleh"
```

## 3. Kardinalitas dan partisipasi

| Entitas A | Relasi | Entitas B | (min, max) | Keterangan bisnis |
|---|---|---|---|---|
| PEMASOK | MEMILIKI NOTA | PEMBELIAN | (0, N) | Pemasok baru boleh belum punya nota |
| PEMBELIAN | BERISI | PEMBELIAN_DETAIL | (1, N) | Nota wajib punya minimal satu item (dijaga validasi) |
| SPAREPART | DIRUJUK | PEMBELIAN_DETAIL | (0, N) | Barang yang sama bisa dibeli berkali-kali dari pemasok berbeda |
| SPAREPART | BERGERAK | GERAKAN_STOK | (0, N) | Setiap pembelian/koreksi/pemakaian tercatat |
| USER | MENCATAT | PEMBELIAN, GERAKAN_STOK | (0, 1) | Admin pencatat; boleh kosong bila data lama |

Pemasok dan sparepart **tidak** berhubungan langsung. Hubungannya many-to-many lewat
`tb_pembelian_detail`, karena satu sparepart bisa dibeli dari banyak pemasok dan satu pemasok
menjual banyak sparepart.

## 4. Kamus atribut

### 4.1 `tb_pemasok`

| Kolom | Tipe | Aturan |
|---|---|---|
| `id_pemasok` | bigint PK | surrogate, auto-increment |
| `nama` | varchar(100) | wajib, unik setelah dinormalkan (validasi aplikasi) |
| `no_hp` | varchar(20) | opsional, 10–13 angka |
| `alamat` | text | opsional |
| `catatan` | text | opsional, mis. syarat pembayaran |
| `aktif` | boolean | default true; nonaktif tidak muncul di form pembelian |
| timestamps | | |

### 4.2 `tb_pembelian`

| Kolom | Tipe | Aturan |
|---|---|---|
| `id_pembelian` | bigint PK | surrogate |
| `kode_pembelian` | varchar(30) | **UNIQUE**, format `PBL-YYYYMMDD-NNN` |
| `id_pemasok` | FK `tb_pemasok` | wajib, `restrictOnDelete` |
| `tanggal` | date | tidak boleh masa depan |
| `status_bayar` | enum `tunai`,`utang` | default `tunai` |
| `jatuh_tempo` | date | wajib bila utang, ≥ tanggal |
| `dibayar_at` | datetime | kosong = belum lunas |
| `total` | decimal(12,2) | dihitung server dari detail |
| `dicatat_oleh` | FK `tb_user` | nullable, `nullOnDelete` |
| `catatan` | text | opsional |
| `dibatalkan_at`, `alasan_batal` | datetime, text | penanda batal, nota tidak dihapus |
| timestamps | | |

### 4.3 `tb_pembelian_detail`

| Kolom | Tipe | Aturan |
|---|---|---|
| `id_detail_beli` | bigint PK | surrogate |
| `id_pembelian` | FK | wajib, `cascadeOnDelete` |
| `id_sparepart` | FK `tb_sparepart` | wajib, `restrictOnDelete` |
| `jumlah` | unsigned smallint | 1 sampai `Sparepart::STOK_MAKS` |
| `harga_beli` | decimal(12,2) | snapshot harga saat nota dibuat |
| `subtotal` | decimal(12,2) | jumlah × harga beli |
| `stok_sebelum`, `stok_sesudah` | unsigned int | jejak audit perubahan stok |
| timestamps | | |

### 4.4 `tb_gerakan_stok` (pendukung)

| Kolom | Tipe | Aturan |
|---|---|---|
| `id_gerakan` | bigint PK | surrogate |
| `id_sparepart` | FK | wajib, `cascadeOnDelete` |
| `jenis` | enum `masuk`,`keluar`,`koreksi` | |
| `jumlah`, `stok_sebelum`, `stok_sesudah` | unsigned int | |
| `sumber` | varchar(20) | `pembelian`, `pesanan`, `koreksi` |
| `id_sumber` | bigint nullable | id nota atau id detail pemakaian |
| `keterangan` | varchar(255) | wajib untuk koreksi |
| `dicatat_oleh` | FK `tb_user` nullable | `nullOnDelete` |
| `waktu` | datetime | |
| timestamps | | |

## 5. Kunci

| Tabel | PK fisik (surrogate) | Kunci kandidat | Dijaga di |
|---|---|---|---|
| `tb_pemasok` | `id_pemasok` | `nama` ternormalisasi | validasi aplikasi |
| `tb_pembelian` | `id_pembelian` | `kode_pembelian` | `UNIQUE` database |
| `tb_pembelian_detail` | `id_detail_beli` | `id_pembelian` + `id_sparepart` | `UNIQUE` database |
| `tb_gerakan_stok` | `id_gerakan` | — | mengikuti sumbernya |

Catatan: `id_pemasok` auto-increment adalah surrogate key yang sah; kunci bisnis tetap ada. Untuk
detail, pasangan `id_pembelian` + `id_sparepart` sudah dijaga `UNIQUE` di database.

## 6. Aturan integritas

- Menghapus pemasok ditolak bila sudah punya nota (`restrictOnDelete`); nonaktifkan saja.
- Menghapus nota membawa semua detailnya (`cascadeOnDelete`), tetapi aplikasi memilih membatalkan
  nota (menandai `dibatalkan_at`) agar riwayat utuh.
- Sparepart yang sudah tercatat di nota tidak bisa dihapus (`restrictOnDelete`).
- Satu sparepart hanya boleh muncul satu kali per nota (dijaga `UNIQUE` database dan validasi aplikasi).
- Total nota dihitung server dari subtotal; nilai kiriman klien diabaikan.
- Stok bertambah lewat pembelian dan kembali lewat pembatalan; setiap perubahan menulis baris
  `tb_gerakan_stok`.
- Utang yang jatuh tempo muncul di panel dashboard tanpa memblokir transaksi.

## 7. Celah yang diakui

| Hal | Keadaan sekarang | Rencana |
|---|---|---|
| Pasangan (`id_pembelian`,`id_sparepart`) | **Sudah** `UNIQUE` di database (migration 3 Des 2026) | — |
| Nama pemasok unik | Dijaga validasi aplikasi | Pertimbangkan `UNIQUE` nama ternormalisasi |
| Pemasok–sparepart per harga | Tidak ada harga khusus per pemasok | Tabel pivot `tb_sparepart_pemasok` bila dibutuhkan |

## 8. Mengapa pemasok tidak ditaruh di `tb_sparepart`

Menaruh `id_pemasok` di `tb_sparepart` akan memaksa satu sparepart hanya berasal dari satu pemasok.
Padahal bengkel bisa membeli Busi dari beberapa toko. Relasi many-to-many lewat nota pembelian sudah
benar secara normalisasi dan tidak menduplikasi fakta "dibeli dari siapa".

Alternatif bila nanti perlu harga khusus per pemasok: tabel pivot `tb_sparepart_pemasok` dengan
`harga_beli_terakhir`, `kode_barang_pemasok`, dan `pemasok_utama`. Tabel itu **belum** ada dan tidak
dibuat pada dokumen ini.

## 9. Hubungan dengan komisi

Komisi di dashboard dihitung sistem dari **selisih harga jual saat dipakai dan harga beli rata-rata**
sparepart, dikali unit yang disetujui pada bulan berjalan. Persen komisi per pemasok sudah dihapus.
Kaitan ke pemasok hanya sebagai asal barang, bukan dasar perhitungan.

## 10. Catatan untuk penilaian

> "Relasi pemasok dan sparepart saya modelkan many-to-many lewat nota pembelian, bukan dengan
> menaruh kolom pemasok di master sparepart. Dengan begitu satu barang bisa dibeli dari beberapa
> toko, fakta pembelian tidak terduplikasi, dan integritas dijaga foreign key. PK memakai surrogate
> key, sedangkan kunci bisnis `kode_pembelian` sudah `UNIQUE` di database."
