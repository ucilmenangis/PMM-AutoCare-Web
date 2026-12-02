# Konsep Rancangan Basis Data
## Sistem Informasi Pelayanan dan Penjadwalan Servis Mobil — Bengkel PMM AUTO (Versi Revisi)

---

## 1. Latar Belakang & Prinsip Rancangan

Basis data dirancang sebagai **satu kesatuan** yang diakses bersama oleh aplikasi website dan aplikasi mobile melalui **REST API**, sehingga tidak ada duplikasi data antar platform.

Perubahan utama pada versi revisi ini:
- Seluruh tabel diberi awalan `tb_`.
- Akun login untuk mekanik **dihapus** — data mekanik diinput dan dikelola langsung oleh admin.
- Proses pembayaran disederhanakan menjadi **transfer manual**, tanpa payment gateway pihak ketiga.
- Ditambahkan tabel `tb_keluhan_tambahan` untuk menampung temuan baru saat pengerjaan — **dihapus 10 November 2026**; temuan kini dicatat sebagai tambahan jasa/sparepart.

### Kunci: surrogate dan kunci kandidat

Setiap tabel memakai **surrogate key** `id_*` auto-increment sebagai primary key fisik. Ini pilihan
implementasi yang sah: nilainya tunggal, tidak berubah, dan tidak bergantung pada data bisnis.

Aturan relasional tetap terpenuhi karena entitas yang punya **kunci bisnis** juga mendeklarasikannya
sebagai **kunci kandidat** dengan `UNIQUE` di database (`email`, `plat_nomor`, `kode_pesanan`,
`tanggal + jam_mulai` slot, `id_pesanan` pada pembayaran). Foreign key menjaga referential integrity;
tipe kolom, `ENUM`, dan batas nilai menjaga domain integrity.

---

## 2. Konsep Entitas Utama

| Kelompok | Tabel Terkait | Inti Konsep |
|---|---|---|
| Pengguna & Kendaraan | `tb_user`, `tb_pelanggan`, `tb_mobil`, `tb_mekanik` | Satu akun `tb_user` dapat berperan sebagai pelanggan, admin, atau pemilik. Mekanik berdiri sendiri tanpa akun login. |
| Pemesanan & Penjadwalan | `tb_pesanan`, `tb_slot_jadwal` | `tb_pesanan` adalah pusat sistem, menghubungkan pelanggan, mobil, dan slot jadwal (slot bersifat opsional untuk pelanggan walk-in). |
| Pengerjaan, Tes & Riwayat | `tb_pengerjaan`, `tb_tes_akhir`, `tb_riwayat_status`, `tb_notifikasi` | Mencatat proses servis, hasil tes mekanik, riwayat status, dan notifikasi ke pelanggan. |
| Rincian Biaya | `tb_jenis_layanan`, `tb_detail_layanan`, `tb_sparepart`, `tb_detail_sparepart` | Relasi banyak-ke-banyak antara pesanan dengan layanan/sparepart, diwujudkan lewat tabel penghubung. |
| Pembayaran | `tb_metode_bayar`, `tb_pembayaran` | Setiap pesanan memiliki satu data pembayaran (transfer manual/tunai), diverifikasi oleh admin. |

---

## 3. ERD Relasional — Ringkasan Kardinalitas

```mermaid
erDiagram
    tb_user ||--o| tb_pelanggan : "1 ke 1"
    tb_user |o--o{ tb_otp_email : "1 ke N (opsional)"
    tb_pelanggan ||--o{ tb_mobil : "1 ke N"
    tb_pelanggan ||--o{ tb_pesanan : "1 ke N"
    tb_mobil ||--o{ tb_pesanan : "1 ke N"
    tb_slot_jadwal ||--o{ tb_pesanan : "1 ke N (opsional)"
    tb_pesanan ||--o{ tb_pengerjaan : "1 ke N"
    tb_mekanik ||--o{ tb_pengerjaan : "1 ke N"
    tb_mekanik ||--o{ tb_mekanik_keahlian : "1 ke N"
    tb_pesanan ||--o{ tb_riwayat_status : "1 ke N"
    tb_pesanan ||--o{ tb_notifikasi : "1 ke N"
    tb_pesanan ||--o{ tb_detail_layanan : "1 ke N"
    tb_jenis_layanan ||--o{ tb_detail_layanan : "1 ke N"
    tb_pesanan ||--o{ tb_detail_sparepart : "1 ke N (opsional)"
    tb_sparepart ||--o{ tb_detail_sparepart : "1 ke N"
    tb_pesanan ||--o| tb_pembayaran : "1 ke 1 (opsional)"
    tb_metode_bayar ||--o{ tb_pembayaran : "1 ke N"
    tb_pesanan ||--o{ tb_tes_akhir : "1 ke N"
    tb_pesanan ||--o| tb_jadwal_pesanan : "1 ke 1 (snapshot deadline)"
    tb_pemasok ||--o{ tb_pembelian : "1 ke N"
    tb_pembelian ||--o{ tb_pembelian_detail : "1 ke N"
    tb_sparepart ||--o{ tb_pembelian_detail : "1 ke N"
    tb_sparepart ||--o{ tb_gerakan_stok : "1 ke N"
```

**Poin penting:**
- `tb_pesanan` adalah entitas pusat yang menghubungkan hampir semua tabel lain.
- `tb_user` adalah supertype akun; `tb_pelanggan` adalah subtype yang hanya terisi untuk role `pelanggan` (lihat §4.2).
- `tb_mekanik` **tidak** terhubung ke `tb_user` (tidak ada akun login mekanik).
- `id_slot` pada `tb_pesanan` bisa `NULL` untuk pelanggan yang datang langsung (walk-in).
- Sparepart bersifat opsional — tidak semua servis memerlukan penggantian sparepart.
- Stok sparepart diubah lewat pemakaian pesanan dan pembelian; setiap perubahan dicatat di `tb_gerakan_stok`.

---

## 4. Konsep ERD Notasi Chen (Konseptual)

Notasi Chen digunakan untuk pemodelan tingkat konsep (tanpa kunci tamu), dengan kardinalitas format **(min, max)**.

| Simbol | Makna | Contoh Penerapan |
|---|---|---|
| Elips bergaris bawah | Kunci kandidat/bisnis (dalam ERD konseptual) | `email` pada USER, `plat_nomor` pada MOBIL, `kode_pesanan` pada PESANAN |
| Elips garis putus-putus | Atribut turunan (dihitung dari data lain) | `total_biaya` pada PESANAN, `terisi` pada SLOT_JADWAL |
| Persegi panjang ganda | Entitas lemah (bergantung pada induk) | DETAIL_LAYANAN, DETAIL_SPAREPART, PEMBELIAN_DETAIL |
| Belah ketupat ganda | Relasi pengidentifikasi entitas lemah | Relasi MEMILIKI dari PESANAN ke entitas lemah |
| Garis ganda | Partisipasi total (wajib) | Setiap MOBIL wajib dimiliki PELANGGAN |

Catatan: `id_*` auto-increment adalah keputusan **fisik** (implementasi MySQL). Di ERD konseptual,
yang digarisbawahi adalah kunci bisnis/kandidat, bukan `id_*`. Entitas lemah tetap memakai identitas
gabungan dari induknya ditambah atribut pembeda.

### 4.1 Kunci kandidat per entitas

| Entitas | Kunci kandidat | Dijaga di database | Bukti |
|---|---|---|---|
| USER | `email` | `UNIQUE` | `create_users_table:17` |
| PELANGGAN | `id_user` | `UNIQUE` (relasi 1:1) | `create_tb_pelanggan_table:14` |
| MOBIL | `plat_nomor` | `UNIQUE` | `create_tb_mobil_table:16` |
| SLOT_JADWAL | `tanggal` + `jam_mulai` | `UNIQUE` gabungan | `create_tb_slot_jadwal_table:21` |
| PESANAN | `kode_pesanan` | `UNIQUE` | `create_tb_pesanan_table:13` |
| PEMBAYARAN | `id_pesanan` | `UNIQUE` (satu nota per pesanan) | `create_tb_pembayaran_table:20` |
| NOTIFIKASI | `dedupe_key` | `UNIQUE` | `add_deadline_fields_to_tb_notifikasi_table:24` |
| MEKANIK_KEAHLIAN | `id_mekanik` + `keahlian` | `UNIQUE` gabungan | `create_tb_mekanik_keahlian_table:19` |
| TES_AKHIR | `id_pesanan` + `putaran` | `UNIQUE` gabungan | `create_tb_tes_akhir_table:26` |
| PEMBELIAN | `kode_pembelian` | `UNIQUE` | `create_tb_pembelian_table:16` |

Entitas tanpa kunci bisnis tunggal yang wajar: `tb_riwayat_status`, `tb_notifikasi` (per pesanan),
`tb_pengerjaan`, `tb_detail_layanan`, `tb_detail_sparepart`. Untuk entitas rincian, identitasnya
ditentukan oleh induk + atribut; sebagian baru dijaga validasi aplikasi, lihat §8.

### 4.2 Spesialisasi USER

`tb_user` adalah **supertype** akun; peran dibedakan oleh kolom `role`. Pemetaan ke tabel fisik:

| Subtype | Atribut khusus | Tabel fisik | Partisipasi |
|---|---|---|---|
| PELANGGAN | `alamat`, `nama`, `no_hp` | `tb_pelanggan` (1:1 dengan `tb_user`) | Tidak semua USER |
| ADMIN | — | `tb_user` (`role = admin`) | Tidak semua USER |
| PEMILIK | — | `tb_user` (`role = pemilik`) | Tidak semua USER |

Catatan jujur: `nama` dan `no_hp` di `tb_pelanggan` masih menyalin nilai dari `tb_user`. Itu
duplikasi antar tabel, bukan pelanggaran 3NF di dalam satu relasi; rencana normalisasinya ada di §8.2.

**Relasi konseptual kunci:**
- USER —(0,1)— MEMILIKI AKUN —(1,1)— PELANGGAN → tidak semua akun adalah pelanggan.
- PELANGGAN —(0,N)— MEMILIKI —(1,1)— MOBIL → mobil wajib punya satu pemilik.
- PELANGGAN —(0,N)— MENGAJUKAN —(1,1)— PESANAN → pesanan wajib diajukan satu pelanggan.
- SLOT_JADWAL —(0,N)— MENAMPUNG —(0,1)— PESANAN → pesanan boleh tanpa slot (walk-in).
- MEKANIK —(0,N)— DIKERJAKAN —(0,N)— PESANAN → relasi banyak-ke-banyak, dicatat admin (`dicatat_oleh`).
- PESANAN —(1,N)— DICATAT PADA —(1,1)— RIWAYAT_STATUS → setiap pesanan wajib punya minimal satu riwayat status.
- PESANAN —(0,N)— MEMICU —(1,1)— NOTIFIKASI → perubahan status dapat memicu notifikasi.
- PESANAN —(0,N)— MEMILIKI —(1,1)— DETAIL_LAYANAN → layanan opsional saat booking dan saat mulai dikerjakan; pesanan baru bisa selesai bila punya minimal satu jasa atau sparepart yang disetujui.
- PESANAN —(0,N)— MEMILIKI —(1,1)— DETAIL_SPAREPART → sparepart opsional.
- PESANAN —(0,1)— DILUNASI DENGAN —(1,1)— PEMBAYARAN → pesanan boleh belum memiliki pembayaran.

---

## 5. Kamus Data — Ringkasan Tabel

| No | Tabel | Fungsi Utama | PK fisik (surrogate) | Kunci kandidat (UNIQUE) | Kunci tamu |
|---|---|---|---|---|---|
| 1 | `tb_user` | Akun pengguna (pelanggan/admin/pemilik) | `id_user` | `email` | — |
| 2 | `tb_pelanggan` | Data tambahan pelanggan | `id_pelanggan` | `id_user` | `id_user` |
| 3 | `tb_mekanik` | Data mekanik (tanpa akun) | `id_mekanik` | — (nama bukan unik) | — |
| 4 | `tb_mobil` | Data kendaraan pelanggan | `id_mobil` | `plat_nomor` | `id_pelanggan` |
| 5 | `tb_slot_jadwal` | Kuota jadwal servis | `id_slot` | `tanggal` + `jam_mulai` | — |
| 6 | `tb_pesanan` | Transaksi servis (pusat sistem) | `id_pesanan` | `kode_pesanan` | `id_pelanggan`, `id_mobil`, `id_slot` |
| 7 | `tb_pengerjaan` | Catatan pengerjaan servis | `id_pengerjaan` | — | `id_pesanan`, `id_mekanik`, `dicatat_oleh` |
| 8 | `tb_keluhan_tambahan` | Dihapus pada revisi 10 Nov 2026 | — | — | — |
| 9 | `tb_riwayat_status` | Jejak perubahan status pesanan | `id_riwayat` | — | `id_pesanan`, `diubah_oleh` |
| 10 | `tb_jenis_layanan` | Daftar layanan & tarif | `id_layanan` | — (nama dijaga aplikasi) | — |
| 11 | `tb_detail_layanan` | Rincian layanan per pesanan | `id_detail` | belum `UNIQUE` di DB (§8) | `id_pesanan`, `id_layanan` |
| 12 | `tb_sparepart` | Persediaan sparepart | `id_sparepart` | — (nama dijaga aplikasi) | — |
| 13 | `tb_detail_sparepart` | Rincian sparepart per pesanan | `id_detail` | belum `UNIQUE` di DB (§8) | `id_pesanan`, `id_sparepart` |
| 14 | `tb_metode_bayar` | Daftar metode pembayaran | `id_metode` | — | — |
| 15 | `tb_pembayaran` | Transaksi pembayaran | `id_pembayaran` | `id_pesanan` | `id_pesanan`, `id_metode`, `diverifikasi_oleh` |
| 16 | `tb_notifikasi` | Notifikasi ke pelanggan | `id_notifikasi` | `dedupe_key` | `id_pesanan` |
| 17 | `tb_jadwal_pesanan` | Snapshot deadline & audit reschedule | `id_jadwal` | `id_pesanan` + `versi` | `id_pesanan` |
| 18 | `tb_mekanik_keahlian` | Keahlian tiap mekanik | `id_mekanik_keahlian` | `id_mekanik` + `keahlian` | `id_mekanik` |
| 19 | `tb_tes_akhir` | Hasil tes mekanik per putaran | `id_tes` | `id_pesanan` + `putaran` | `id_pesanan` |
| 20 | `tb_otp_email` | Kode verifikasi email | `id_otp` | — (satu kode aktif dijaga aplikasi) | `id_user` |
| 21 | `tb_pemasok` | Master pemasok sparepart | `id_pemasok` | — (nama dijaga aplikasi) | — |
| 22 | `tb_pembelian` | Nota pembelian sparepart | `id_pembelian` | `kode_pembelian` | `id_pemasok`, `dicatat_oleh` |
| 23 | `tb_pembelian_detail` | Item pada nota pembelian | `id_detail_beli` | belum `UNIQUE` di DB (§8) | `id_pembelian`, `id_sparepart` |
| 24 | `tb_gerakan_stok` | Kartu stok (masuk/keluar/koreksi) | `id_gerakan` | — | `id_sparepart`, `dicatat_oleh` |

---

## 6. Alur Konsep Bisnis Singkat

1. **Registrasi & Kendaraan** — Pengguna mendaftar (`tb_user`), menjadi pelanggan (`tb_pelanggan`), lalu mendaftarkan mobilnya (`tb_mobil`).
2. **Pemesanan Servis** — Pelanggan mengajukan pesanan (`tb_pesanan`), bisa memilih slot jadwal (`tb_slot_jadwal`) atau datang langsung (walk-in).
3. **Pengerjaan & Tes** — Admin mencatat penugasan mekanik dan progres (`tb_pengerjaan`), lalu hasil tes mekanik sebelum Siap Dicek (`tb_tes_akhir`).
4. **Rincian Biaya** — Layanan (`tb_detail_layanan`) dan sparepart (`tb_detail_sparepart`, opsional) dicatat, lalu dijumlahkan menjadi `total_biaya` pada `tb_pesanan`.
5. **Perubahan Status & Notifikasi** — Setiap perubahan status dicatat (`tb_riwayat_status`) dan dapat memicu notifikasi (`tb_notifikasi`) ke pelanggan.
6. **Pembayaran** — Pelanggan membayar via transfer manual/tunai (`tb_pembayaran`), diverifikasi oleh admin, dengan metode dari `tb_metode_bayar`.

---

## 7. Karakteristik Rancangan yang Menonjol

- **Sentralisasi via `tb_pesanan`**: hampir seluruh proses bisnis (pengerjaan, tes akhir, pembayaran, notifikasi, riwayat status) terhubung ke satu titik transaksi.
- **Tanpa akun mekanik**: menyederhanakan keamanan sistem karena semua input mekanik dilakukan atas nama admin (`dicatat_oleh`, `ditambahkan_oleh`, `diubah_oleh` selalu merujuk ke `tb_user`).
- **Fleksibilitas pemesanan**: mendukung baik pelanggan yang menjadwalkan lewat aplikasi maupun yang datang langsung (walk-in), lewat kolom `id_slot` yang nullable dan `kanal_pesan`.
- **Pembayaran manual terverifikasi**: tanpa payment gateway, tetapi tetap ada jejak audit lewat `nota`, `status_bayar`, dan `diverifikasi_oleh`.
- **Entitas lemah untuk rincian**: `tb_detail_layanan`, `tb_detail_sparepart`, dan `tb_pembelian_detail` tidak punya arti tanpa induknya (`tb_pesanan` / `tb_pembelian`) — sesuai kaidah entitas lemah pada model Chen.

---

## 8. Tanggapan atas Kritik: Auto-Increment dan ERD

**1. Auto-increment bukan pelanggaran aturan relasional.** Model relasional mewajibkan setiap relasi
punya **minimal satu kunci kandidat**, lalu salah satunya dipilih sebagai primary key. Kunci
auto-increment (`surrogate key`) sah dipakai asalkan kunci bisnisnya tetap dideklarasikan unik
sebagai kunci kandidat. Entity integrity dijaga karena PK unik dan tidak boleh null; referential
integrity dijaga foreign key.

**2. Kunci bisnis di proyek ini sudah dijaga `UNIQUE`**, bukan hanya oleh aplikasi:
`tb_user.email`, `tb_mobil.plat_nomor`, `tb_pesanan.kode_pesanan`, `tb_slot_jadwal(tanggal, jam_mulai)`,
`tb_pembayaran.id_pesanan`, `tb_pelanggan.id_user`, `tb_mekanik_keahlian(id_mekanik, keahlian)`,
`tb_tes_akhir(id_pesanan, putaran)`, dan `tb_pembelian.kode_pembelian`.

**3. Perbedaan ERD konseptual dan implementasi fisik.** Di notasi Chen, kunci konseptual yang
digarisbawahi adalah kunci bisnis (mis. `email`, `plat_nomor`, `kode_pesanan`). `id_*`
auto-increment adalah keputusan fisik MySQL dan tidak ditampilkan sebagai kunci konseptual.
Pemisahan ini yang membuat rancangan terbaca sebagai model, bukan daftar tabel.

### 8.1 Celah yang diakui

| Hal | Keadaan sekarang | Rencana |
|---|---|---|
| `tb_detail_layanan` | Aturan "satu layanan per pesanan" dijaga validasi aplikasi; belum ada `UNIQUE(id_pesanan, id_layanan)` di DB | Tambah migration `UNIQUE` gabungan |
| `tb_detail_sparepart` | Boleh beberapa baris; keputusan bisnis apakah satu sparepart hanya satu baris per pesanan belum final | Tetapkan aturan lalu tambah `UNIQUE` bila perlu |
| `tb_pembelian_detail` | Satu sparepart per nota dijaga validasi controller; belum `UNIQUE(id_pembelian, id_sparepart)` | Tambah migration `UNIQUE` gabungan |
| Tabel master (layanan, sparepart, pemasok, metode bayar) | Keunikan nama dijaga validasi aplikasi, bukan `UNIQUE` DB | Pertimbangkan `UNIQUE` nama ternormalisasi |
| `tb_pelanggan.nama`, `tb_pelanggan.no_hp` | Nilainya sama dengan `tb_user` | Pindahkan sumber data ke `tb_user` saja (§8.2) |

Celah ini ditulis apa adanya. Tidak diklaim sudah selesai.

### 8.2 Duplikasi `nama` dan `no_hp` pada pelanggan

- **Fakta:** `tb_user.name`, `tb_user.no_hp`, `tb_pelanggan.nama`, dan `tb_pelanggan.no_hp` menyimpan
  nilai yang sama. Seeder dan `PelangganController` mengisi keduanya sekaligus.
- **Klasifikasi:** duplikasi **antar tabel** (controlled redundancy yang tidak perlu). Bukan
  pelanggaran 3NF di dalam satu relasi, karena `id_user` adalah kunci kandidat `tb_pelanggan`.
- **Risiko:** anomali ubah — nama atau no HP diubah di satu tabel, tabel lain bisa tertinggal.
- **Rencana:** `tb_pelanggan` hanya menyimpan `alamat`; nama dan no HP dibaca lewat relasi `user`.
  Dampaknya sekitar 11 file (model, controller, resource API, view, seeder, test). Dikerjakan di
  branch terpisah setelah penilaian, bukan langsung di `main`.

### 8.3 Kalimat siap dibacakan

> "Primary key yang saya pakai adalah surrogate key. Kunci bisnisnya tetap ada dan dijaga `UNIQUE`
> di database — email, plat nomor, kode pesanan, tanggal dan jam slot, serta id_pesanan pada
> pembayaran. Jadi entity integrity dan referential integrity terpenuhi. Auto-increment hanyalah
> implementasi fisik MySQL; di ERD konseptual kunci bisnisnya yang saya tandai. Dua aturan rincian
> masih dijaga aplikasi dan sedang saya pindahkan menjadi `UNIQUE` di database."

---

## 9. Daftar Istilah

| Istilah | Arti singkat |
|---|---|
| Surrogate key | Kunci teknis tanpa makna bisnis, mis. `id_user` auto-increment |
| Natural key | Kunci bermakna dari data, mis. `email`, `plat_nomor` |
| Kunci kandidat | Kolom/gabungan yang unik dan bisa dipilih sebagai PK |
| Entity integrity | PK unik dan tidak boleh null |
| Referential integrity | FK harus menunjuk baris induk yang ada |
| Domain integrity | Nilai sesuai tipe, `ENUM`, dan batas yang ditetapkan |
| Entitas lemah | Entitas yang identitasnya bergantung pada induk |
| Kardinalitas (min,max) | Batas jumlah keterlibatan entitas dalam relasi |
| Normalisasi | Penataan atribut agar tidak berulang dan tidak anomali |
