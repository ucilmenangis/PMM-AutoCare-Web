# PRD Pembelian Sparepart (Pengadaan Barang)

Ditulis 1 Desember 2026. Web: Alif. Mobile: tidak berubah. Menunggu ACC sebelum dikerjakan.
Dokumen ini melengkapi alur stok yang hilang: barang masuk saat bengkel membeli sparepart dari
pemasok, beserta harga beli, kartu stok, dan utang.

## 1. Masalah

Alur saat ini berhenti di pemakaian. Stok hanya **berkurang**:

- `SparepartService::catatPemakaian()` → `decrement('stok')`
- saat item disetujui pelanggan → `decrement('stok')`
- `hapusPemakaian()` → `increment('stok')` bila item batal

Tidak ada jalur **stok masuk**. Akibatnya:

1. Saat stok habis dan bengkel membeli ke bengkel lain, tidak ada catatan pembelian, harga beli,
   maupun pemasok.
2. Untuk menaikkan stok, admin mengedit `stok` langsung di master sparepart — tanpa transaksi,
   tanpa `lockForUpdate`, dan **tanpa riwayat**. Selisih stok tidak bisa dijelaskan saat audit.
3. Ringkasan persediaan memakai harga jual (`harga × stok`), bukan modal.
4. Stok menipis/habis hanya terlihat di halaman sparepart, tidak muncul di panel Perlu Tindakan.

## 2. Keputusan

| Aspek | Keputusan |
|---|---|
| Bentuk alur | Catat pembelian langsung; stok bertambah saat disimpan |
| Pemasok | Master pemasok (nama, no HP, alamat, catatan, aktif) |
| Harga beli | Rata-rata tertimbang per sparepart |
| Pembayaran | Tunai atau utang dengan jatuh tempo; utang bisa ditandai lunas |
| Riwayat stok | Kartu stok per sparepart |
| Akses | Admin mencatat; pemilik hanya membaca |

## 3. Alur

```mermaid
flowchart LR
  A[Stok menipis atau habis] --> B[Saran Pembelian]
  B --> C[Catat pembelian]
  C --> D{Pilih pemasok, tanggal,<br/>tunai atau utang}
  D --> E[Tambah baris: sparepart,<br/>jumlah, harga beli]
  E --> F[Simpan]
  F --> G[Stok bertambah<br/>harga rata-rata dihitung<br/>kartu stok bertambah]
  G --> H{Utang?}
  H -->|ya| I[Panel: utang jatuh tempo]
  I --> J[Tandai lunas]
  H -->|tidak| K[Selesai]
```

## 4. Data baru

### 4.1 `tb_pemasok`

| Kolom | Tipe | Catatan |
|---|---|---|
| `id_pemasok` | bigint PK | |
| `nama` | varchar(100) | unik setelah dinormalkan (pola `Sparepart::normalkanNama`) |
| `no_hp` | varchar(20) | 10–13 angka (`ValidasiNama::ATURAN_NO_HP`) |
| `alamat` | text nullable | |
| `catatan` | text nullable | |
| `aktif` | boolean default true | nonaktif tidak muncul di form pembelian |
| timestamps | | |

### 4.2 `tb_pembelian`

| Kolom | Tipe | Catatan |
|---|---|---|
| `id_pembelian` | bigint PK | |
| `kode_pembelian` | varchar(30) unik | `PBL-YYYYMMDD-NNN`, urut per hari |
| `id_pemasok` | FK `tb_pemasok` | `restrictOnDelete` |
| `tanggal` | date | tidak boleh masa depan |
| `status_bayar` | enum `tunai`, `utang` | default `tunai` |
| `jatuh_tempo` | date nullable | wajib bila `utang`, ≥ `tanggal` |
| `dibayar_at` | datetime nullable | terisi saat "Tandai lunas" |
| `total` | decimal(12,2) | dihitung server dari detail |
| `dicatat_oleh` | FK `tb_user` nullable | `nullOnDelete` |
| `catatan` | text nullable | |
| timestamps | | |

Index: `tanggal`, `id_pemasok`, `(status_bayar, jatuh_tempo)`.

### 4.3 `tb_pembelian_detail`

| Kolom | Tipe | Catatan |
|---|---|---|
| `id_detail_beli` | bigint PK | |
| `id_pembelian` | FK | `cascadeOnDelete` |
| `id_sparepart` | FK `tb_sparepart` | `restrictOnDelete` |
| `jumlah` | unsigned smallint | 1 sampai `Sparepart::STOK_MAKS` |
| `harga_beli` | decimal(12,2) | harga beli saat itu (snapshot) |
| `subtotal` | decimal(12,2) | `jumlah × harga_beli` |
| `stok_sebelum` | unsigned int | untuk audit |
| `stok_sesudah` | unsigned int | untuk audit |

### 4.4 `tb_gerakan_stok`

| Kolom | Tipe | Catatan |
|---|---|---|
| `id_gerakan` | bigint PK | |
| `id_sparepart` | FK | `restrictOnDelete` |
| `jenis` | enum `masuk`, `keluar`, `koreksi` | |
| `jumlah` | unsigned int | selisih absolut |
| `stok_sebelum` | unsigned int | |
| `stok_sesudah` | unsigned int | |
| `sumber` | varchar(20) | `pembelian`, `pesanan`, `koreksi` |
| `id_sumber` | bigint nullable | id pembelian / id detail sparepart |
| `keterangan` | varchar(255) nullable | wajib untuk koreksi |
| `dicatat_oleh` | FK `tb_user` nullable | |
| `waktu` | datetime | |
| timestamps | | |

Index: `(id_sparepart, waktu)`, `(sumber, id_sumber)`.

### 4.5 Perubahan `tb_sparepart`

- Tambah `harga_beli` decimal(12,2) default 0 — **rata-rata tertimbang**, bukan harga terakhir.
- `harga` tetap berarti harga jual.

## 5. Aturan bisnis

### 5.1 Stok

- Stok bertambah **hanya** lewat pembelian atau koreksi stok.
- Form edit master sparepart tidak lagi punya input `stok`; stok tampil sebagai teks + tombol
  "Koreksi stok". Ini menutup celah audit yang ada sekarang.
- Semua perubahan stok: `DB::transaction` + `lockForUpdate` pada baris sparepart, diurutkan
  `id_sparepart` untuk menghindari deadlock (pola `BookingService`).
- Stok tidak boleh negatif. Koreksi ke 0 diperbolehkan, koreksi ke nilai negatif ditolak validasi.

### 5.2 Harga rata-rata

Rumus saat pembelian disimpan:

```
harga_beli_baru = ((stok_lama × harga_beli_lama) + (jumlah × harga_beli_masuk))
                  ÷ (stok_lama + jumlah)
```

Bila `stok_lama = 0`, `harga_beli_baru = harga_beli_masuk`. Hasil dibulatkan 2 desimal.

### 5.3 Pembelian

- Minimal satu baris item. Maksimal 20 baris per nota.
- Satu sparepart hanya boleh muncul satu kali per nota; jumlahnya digabung di validasi.
- `total` dihitung server dari `subtotal`; nilai kiriman klien diabaikan.
- `kode_pembelian` digenerate per hari; bentrok unik dicoba ulang (pola `kode_pesanan`).
- `harga_beli` minimal 1 dan maksimal 100.000.000 (konstanta terpisah di model `Pembelian`,
  bukan `Sparepart::HARGA_MIN`, karena harga beli bisa di bawah harga jual).
- Tanggal tidak boleh di masa depan (memakai `WaktuBisnis::hariIni()`).
- Utang wajib `jatuh_tempo` dan tidak boleh sebelum `tanggal`.
- Klik ganda tidak membuat dua nota: satu request satu transaksi; kode unik jadi pengaman terakhir.

### 5.4 Pembatalan pembelian

- Hanya admin, dibungkus transaksi.
- Setiap baris diperiksa: bila `stok_sekarang < jumlah` yang pernah masuk, pembatalan ditolak dengan
  pesan "Stok sudah terpakai, pembelian tidak bisa dibatalkan."
- Bila lolos: stok dikurangi kembali, `harga_beli` rata-rata **tidak** dihitung ulang (biarkan;
  jelaskan di catatan PRD bahwa ini pendekatan sederhana), gerakan stok `koreksi` dicatat.
- Nota pembelian yang sudah dibatalkan tidak dihapus dari daftar; beri penanda "Dibatalkan"
  (kolom `dibatalkan_at` + `alasan_batal`) agar riwayat utuh.

### 5.5 Utang

- `dibayar_at` kosong = belum lunas.
- Aksi "Tandai lunas" mengisi `dibayar_at = now()`; tidak boleh dua kali (idempoten).
- Utang yang `jatuh_tempo <= hari ini` dan belum lunas muncul di panel Perlu Tindakan.
- Tidak ada blokir otomatis; ini pengingat, sama seperti pola deadline pesanan.

### 5.6 Koreksi stok

- Wajib alasan 10–255 karakter.
- Mencatat `stok_sebelum`, `stok_sesudah`, selisih, jenis `koreksi`, dan `id_user` pencatat.
- Dipakai untuk stok opname, barang rusak, atau selisih hitung.

### 5.7 Akses

- Halaman pembelian, pemasok, saran, dan kartu stok: admin dan pemilik boleh **melihat**.
- Aksi tulis (catat, batal, tandai lunas, koreksi, CRUD pemasok): grup `admin.only`.
- Pemilik tetap melihat angka modal dan utang; itu inti laporan pemilik.

## 6. Rancangan kode

### 6.1 Migration
Satu migration per tabel baru + satu migration penambah `harga_beli` dan `dibatalkan_at`/`alasan_batal`
di `tb_pembelian`. Additive, tidak ada perubahan destruktif.

### 6.2 Model
`Pemasok`, `Pembelian`, `PembelianDetail`, `GerakanStok`.
`Pembelian` memuat konstanta `STATUS_TUNAI`, `STATUS_UTANG`, `HARGA_BELI_MIN`, `HARGA_BELI_MAKS`,
`MAKS_BARIS = 20`, dan scope `belumLunas()`.

### 6.3 Service
- `PembelianService::catat(array $data, int $idAdmin): Pembelian`
- `PembelianService::batalkan(Pembelian $pembelian, string $alasan, int $idAdmin): void`
- `PembelianService::tandaiLunas(Pembelian $pembelian): void`
- `SparepartService::koreksiStok(Sparepart $sparepart, int $stokBaru, string $alasan, int $idAdmin)`
- `SparepartService` yang sudah ada ditambah pencatatan `GerakanStok` pada tiga titik stok
  (catat pemakaian, item disetujui, hapus pemakaian), tanpa mengubah perilaku bisnisnya.

### 6.4 Controller & route
- `Admin\PembelianController`: `index`, `create`, `store`, `show`, `destroy` (batal), `lunas`, `saran`.
- `Admin\PemasokController`: pola `LayananController` (`index`, `store`, `update`, `destroy`, `toggle`).
- Route index di grup `['auth','admin']`; route tulis di grup `admin.only`. Nama route
  `admin.pembelian.*` dan `admin.pemasok.*`.

### 6.5 View
- `resources/views/pembelian/`: `index`, `tabel-pembelian`, `form-pembelian`, `detail`,
  `saran-pembelian`, `modal-batal-pembelian`.
- `resources/views/pemasok/`: `index`, `tabel-pemasok`, `modal-pemasok`.
- `resources/views/sparepart/`: `modal-koreksi-stok`, `kartu-stok`, dan penyesuaian modal edit.
- Form pembelian memakai `pasangPilihCari` (sudah ada di `resources/js/app.js`) untuk pemasok dan
  sparepart, mengikuti pola pilih pelanggan/sparepart.

### 6.6 Seeder
- `PemasokSeeder`: 3 pemasok contoh (toko oli, bengkel mitra, distributor aki).
- `PembelianSeeder`: 1 pembelian tunai dan 1 utang, memakai sparepart yang stoknya menipis/habis
  (`Minyak Rem DOT 4`, `Kabel Busi`) supaya demo langsung terlihat.
- Seed stok awal sparepart tetap; `harga_beli` diisi dari harga jual dikurangi margin contoh.

## 7. UI

| Halaman | Isi |
|---|---|
| Pembelian (daftar) | Filter tanggal, pemasok, status bayar; 15 per halaman; badge "Utang"/"Lunas"/"Dibatalkan" |
| Catat pembelian | Pemilih pemasok, tanggal, tunai/utang + jatuh tempo, baris item (tambah/hapus), total berjalan |
| Detail pembelian | Header, daftar item, total, tombol Batal (admin), tombol Tandai lunas |
| Saran pembelian | Sparepart `stok <= stok_minimal`, saran jumlah `stok_minimal × 2 − stok`, tombol "Catat pembelian" prefill |
| Pemasok | Tabel + cari, modal tambah/ubah, toggle aktif, hapus ditolak bila pernah dipakai |
| Sparepart | Input stok dihapus dari modal edit; tombol Koreksi stok; tautan Kartu stok |
| Kartu stok | Riwayat masuk/keluar/koreksi, 15 per halaman, menampilkan stok sesudah |
| Panel Perlu Tindakan | Baris "Stok menipis/habis" dan "Utang pembelian jatuh tempo" |

## 8. Laporan

- `ReportService::pembelian($rentang)`: total pembelian, tunai vs utang, per pemasok, jumlah nota.
- Nilai persediaan dipisah: **modal** (`harga_beli × stok`) dan **nilai jual** (`harga × stok`).
- Kartu master sparepart: dua angka itu ditampilkan berdampingan.
- Fase 3: bagian pembelian di laporan pemilik dan PDF (menyusul; mengubah PRD PDF).

## 9. Exception flow

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Stok habis, admin mencatat pembelian | Stok bertambah, harga rata-rata dihitung, kartu stok mencatat `masuk` | rencana |
| Dua admin menyimpan pembelian bersamaan | Setiap nota transaksi sendiri; stok dijaga `lockForUpdate` per sparepart | rencana |
| Klik ganda tombol simpan | Satu request satu nota; kode unik mencegah duplikat | rencana |
| Sparepart sama dua baris dalam satu nota | Ditolak validasi, jumlah digabung di pesan | rencana |
| Harga beli 0 atau melebihi 100 juta | Ditolak validasi per kolom | rencana |
| Tanggal pembelian di masa depan | Ditolak | rencana |
| Utang tanpa jatuh tempo | Ditolak | rencana |
| Jatuh tempo lebih awal dari tanggal pembelian | Ditolak | rencana |
| Pemilik mencoba mencatat pembelian | 403, tombol tidak tampil | rencana |
| Pembelian dibatalkan padahal stok sudah terpakai | Ditolak "Stok sudah terpakai…" | rencana |
| Pembelian dibatalkan, stok cukup | Stok dikurangi kembali, nota ditandai Dibatalkan | rencana |
| Koreksi stok tanpa alasan | Ditolak validasi | rencana |
| Koreksi stok ke nilai negatif | Ditolak | rencana |
| Utang lewat jatuh tempo | Muncul di panel Perlu Tindakan; tidak diblokir | rencana |
| Tandai lunas dua kali | Permintaan kedua tidak mengubah `dibayar_at` | rencana |
| Pemasok dihapus padahal punya pembelian | Ditolak; nonaktifkan saja | rencana |
| Nama pemasok duplikat beda huruf/spasi | Ditolak dengan pesan "Nama ini sudah terdaftar" | rencana |

## 10. Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Pilih pemasok | Puluhan | Combobox dengan kotak cari | Lebih dari 10, tidak nyaman dengan `<select>` |
| Pilih sparepart | Ratusan | Combobox cari, menampilkan stok dan harga | Pola sama dengan catat pemakaian |
| Baris item per nota | 1–20 | Baris dinamis, total berjalan | Nota bengkel jarang lebih dari 20 item |
| Daftar pembelian | Terus bertambah | Filter tanggal + 15 per halaman | Data cepat tumbuh |
| Daftar pemasok | Puluhan | Cari + 15 per halaman | Sama dengan master lain |
| Kartu stok | Ratusan baris per tahun | 15 per halaman, urut terbaru | Harus bisa ditelusuri, tidak bisa dimuat semua |
| Saran pembelian | Puluhan | Tabel + tombol prefill | Fokus ke item yang perlu dibeli |

## 11. Bukti visual

| Jalur | Dilihat di | Hasil |
|---|---|---|
| Catat pembelian tunai, stok bertambah | Browser | [not verified] |
| Catat pembelian utang, muncul di panel | Browser | [not verified] |
| Tandai lunas, badge berubah | Browser | [not verified] |
| Kartu stok menampilkan masuk/keluar/koreksi | Browser | [not verified] |
| Koreksi stok dengan alasan | Browser | [not verified] |
| Batal pembelian saat stok cukup; ditolak saat stok terpakai | Browser | [not verified] |
| Pemilik melihat pembelian tanpa tombol tulis | Browser (akun pemilik) | [not verified] |
| Validasi harga 0, tanggal masa depan, utang tanpa jatuh tempo | Browser | [not verified] |

## 12. Rekomendasi bertahap

1. **Fase 1 (inti)** — tabel baru, pemasok, catat pembelian, stok + harga rata-rata, kartu stok,
   koreksi stok. Tanpa ini fitur tidak bisa diaudit.
2. **Fase 2** — panel Perlu Tindakan (stok kritis, utang jatuh tempo), saran pembelian.
3. **Fase 3** — laporan pembelian + nilai persediaan modal/jual + PDF pemilik.

## 13. Selesai bila

- Stok tidak bisa dinaikkan selain lewat pembelian atau koreksi.
- Harga rata-rata berubah sesuai rumus dan tampil di master sparepart.
- Setiap perubahan stok punya baris di kartu stok yang menyebut sumber dan pencatat.
- Pembelian tunai dan utang bisa dicatat, dibatalkan dengan aturan aman, dan ditandai lunas.
- Panel admin menampilkan stok kritis dan utang jatuh tempo.
- Pemilik bisa melihat semua tanpa bisa mengubah.
- Test: `PembelianTest`, `KoreksiStokTest`, `PemasokTest`, `PembelianPanelTest`, `Kartu StokTest`.
- Tabel §11 terisi, bukan `[not verified]`.
- `.docs/DIAGRAM_ALUR_BENGKEL.md` dan `.docs/EXCEPTION_FLOW_DAN_UI.md` diperbarui.
