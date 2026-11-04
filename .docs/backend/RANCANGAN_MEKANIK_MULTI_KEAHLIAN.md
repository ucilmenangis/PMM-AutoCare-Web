# Rancangan: Mekanik multi-keahlian (tabel pivot)

Status: **diimplementasikan** oleh Alif (`9d9e4ab`, 31 Oktober 2026), di-merge ucil
1 November 2026 bersama test bagian 10 dan perbaikan hitungan batas keahlian di form.
Draft awal ditulis Alif 30 Oktober 2026 (`5b9aba2`); revisi memasukkan hasil review ucil.
Task Notion: "Mekanik: multi-Role. Mekanik tidak hanya memiliki satu keahlian".

## 1. Masalah dan kegunaan nyata

`tb_mekanik.spesialis` hanya menyimpan **satu** nilai (`varchar(50)`), padahal di bengkel
satu mekanik biasa menguasai beberapa bidang (mesin dan kelistrikan, misalnya). Akibatnya:

- Admin yang memilih tim saat menerima pesanan hanya melihat satu keahlian per mekanik,
  sehingga mekanik yang sebenarnya bisa mengerjakan kelistrikan tampak tidak cocok.
- Filter "keahlian" di halaman Mekanik tidak menemukan mekanik yang punya keahlian itu
  sebagai keahlian kedua.

Kosakata keahlian sudah sama dengan kategori layanan di `tb_jenis_layanan.kategori`
(`mesin`, `kelistrikan`, `kaki-kaki`, ditambah `perawatan rutin`). Hubungan ini dipakai di
bagian 11 sebagai usulan lanjutan.

## 2. Keputusan

| # | Keputusan | Hasil | Alasan |
|---|---|---|---|
| 1 | Bentuk penyimpanan | Tabel pivot `tb_mekanik_keahlian` | Bisa di-`JOIN`, bisa `UNIQUE`, mudah dibaca pemula |
| 2 | Tabel master keahlian | Tidak dibuat. Kosakata diambil dari pivot | Keahlian di bengkel hanya 4 sampai 8 macam. Aturan "nama keahlian tidak boleh dobel" dijaga lewat normalisasi (aturan B1), bukan lewat tabel master |
| 3 | Kolom `spesialis` lama | Dihapus setelah data disalin | Dua sumber kebenaran bisa berbeda isi |
| 4 | Kontrak API | `spesialis` tetap ada (keahlian pertama), tambah `keahlian[]` | Aplikasi mobile versi lama tetap jalan |
| 5 | Aplikasi mobile | Tidak diubah di rilis ini | `spesialis` hanya dibaca di model (`pesanan_model_rincian.dart:82`), tidak tampil di layar mana pun |
| 6 | Batas keahlian per mekanik | 1 sampai 4 | Data sekarang hanya punya 4 jenis keahlian |
| 7 | Istilah di layar | **Keahlian** di semua label | Sekarang campur "Spesialis" dan "Keahlian" |
| 8 | Input di form mekanik | Kotak centang dari kosakata yang ada, ditambah satu kolom "Keahlian lain" | Pola yang sama dengan centang pembantu di modal terima; tidak perlu komponen tag baru |
| 9 | Database | Tetap MySQL | Pivot hanya butuh `FOREIGN KEY` dan `UNIQUE` |

## 3. Aturan bisnis

Aturan ini yang dijaga sistem. Setiap baris exception flow di bagian 9 merujuk ke salah
satunya.

**B1. Satu keahlian hanya punya satu nama.** Seperti nama mekanik yang tidak boleh dobel,
"Kelistrikan", "kelistrikan" dan " KELISTRIKAN " adalah keahlian yang sama. Sebelum
validasi, setiap keahlian dirapikan: huruf kecil, spasi tepi dibuang, spasi ganda jadi
satu. Lalu dibandingkan dengan kosakata yang ada tanpa memperhitungkan spasi dan tanda
hubung. Kalau cocok, ejaan yang sudah ada yang dipakai.

| Diketik admin | Kosakata yang ada | Yang tersimpan |
|---|---|---|
| `Kelistrikan` | `kelistrikan` | `kelistrikan` |
| `Kaki Kaki` | `kaki-kaki` | `kaki-kaki` |
| `  AC  Mobil ` | (belum ada) | `ac mobil` (keahlian baru) |
| `Listrik` | `kelistrikan` | `listrik` (sinonim tidak dikenali, lihat bagian 9 baris I7) |

**B2. Satu mekanik punya 1 sampai 4 keahlian, tanpa dobel.** Dobel dihitung setelah
dirapikan menurut B1.

**B3. Keahlian adalah profil mekanik saat ini, bukan riwayat.** Riwayat pengerjaan
menampilkan keahlian mekanik sekarang. Pengerjaan tidak menyimpan salinan keahlian,
karena yang diaudit adalah siapa yang mengerjakan, bukan bidangnya saat itu.

**B4. Keahlian tidak mengunci penugasan.** Di bengkel kecil mekanik serba bisa, jadi admin
tetap boleh menugaskan mekanik mesin ke pesanan kelistrikan. Sistem hanya menampilkan
keahliannya supaya admin memilih dengan sadar.

**B5. Kosakata keahlian berasal dari mekanik yang belum dihapus** (aktif maupun nonaktif).
Mekanik nonaktif tetap dihitung karena bisa aktif kembali. Keahlian yang hanya dimiliki
mekanik terhapus hilang dari saran dan filter.

**B6. Simpan form mekanik itu utuh atau tidak sama sekali.** Kalau satu aturan gagal
(misalnya mekanik masih bertugas lalu dinonaktifkan), keahlian yang diubah di form yang
sama juga tidak tersimpan.

**B7. Hanya admin yang mengubah keahlian.** Pemilik hanya membaca (aturan `kelola-panel`
yang sudah ada).

## 4. Skema database (MySQL)

### 4.1 Tabel baru

```
tb_mekanik_keahlian
├── id_mekanik_keahlian  BIGINT UNSIGNED  PK AUTO_INCREMENT
├── id_mekanik           BIGINT UNSIGNED  FK -> tb_mekanik.id_mekanik (ON DELETE CASCADE)
├── keahlian             VARCHAR(50)      NOT NULL
├── created_at, updated_at
└── UNIQUE (id_mekanik, keahlian)
    INDEX  (keahlian)
```

`VARCHAR(50)` sama dengan kolom lama, supaya data lama yang lebih dari 20 karakter
(sebelum aturan validasi sekarang ada) tidak gagal disalin di MySQL mode strict.
Batas 20 karakter tetap dijaga di validasi.

`ON DELETE CASCADE` hanya terpicu pada hapus permanen. `Mekanik` memakai `SoftDeletes`,
jadi menghapus mekanik dari panel tidak menghapus keahliannya.

### 4.2 Migrasi (2 file, urut)

**File 1: `create_tb_mekanik_keahlian_table`.** Data lama disalin dengan **satu**
pernyataan `INSERT ... SELECT`, jadi tersalin semua atau tidak sama sekali:

```php
Schema::create('tb_mekanik_keahlian', function (Blueprint $table) {
    $table->id('id_mekanik_keahlian');
    $table->unsignedBigInteger('id_mekanik');
    $table->string('keahlian', 50);
    $table->timestamps();

    $table->foreign('id_mekanik')->references('id_mekanik')->on('tb_mekanik')->cascadeOnDelete();
    $table->unique(['id_mekanik', 'keahlian']);
    $table->index('keahlian');
});

// Satu baris keahlian untuk setiap spesialis lama yang tidak kosong, huruf kecil (B1).
DB::statement("
    INSERT INTO tb_mekanik_keahlian (id_mekanik, keahlian, created_at, updated_at)
    SELECT id_mekanik, LOWER(TRIM(spesialis)), CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
    FROM tb_mekanik
    WHERE spesialis IS NOT NULL AND TRIM(spesialis) <> ''
");
```

**File 2: `drop_spesialis_from_tb_mekanik_table`.** `up()` menghapus kolom `spesialis`.
`down()` membuat ulang kolom sebagai `nullable` (tabel sudah berisi data, kolom NOT NULL
tanpa default akan gagal), lalu mengisinya dari keahlian dengan `id_mekanik_keahlian`
terkecil.

Dipisah dua file supaya `migrate:rollback --step=1` mengembalikan kolom lama tanpa
menghapus pivot.

## 5. Model dan relasi

```php
// app/Models/Mekanik.php
/** Urutan tetap: keahlian pertama = yang paling dulu dicatat. */
public function keahlian(): HasMany
{
    return $this->hasMany(MekanikKeahlian::class, 'id_mekanik', 'id_mekanik')
        ->orderBy('id_mekanik_keahlian');
}

/** Label tampilan, misalnya "Mesin, Kelistrikan". */
public function labelKeahlian(): string
{
    return $this->keahlian->pluck('keahlian')->map(fn ($k) => ucfirst($k))->join(', ');
}
```

`MekanikKeahlian` berisi `$table`, `$primaryKey`, `#[Fillable]`, dan relasi `mekanik()`.
Semua daftar mekanik wajib `with('keahlian')` supaya tidak N+1.

## 6. Validasi dan alur simpan

Urutan di `MekanikController::store` dan `update`:

1. **Tolak form lama.** Kalau request membawa `spesialis` tapi tidak membawa `keahlian`,
   artinya admin masih membuka halaman versi sebelum deploy. Balas 422: "Halaman ini
   versi lama. Muat ulang halaman lalu simpan lagi."
2. **Rapikan** setiap keahlian menurut B1 dan cocokkan dengan kosakata yang ada.
3. **Validasi**:

| Field | Aturan | Pesan |
|---|---|---|
| `keahlian` | `required`, `array`, `min:1`, `max:4` | "Pilih minimal satu keahlian mekanik." / "Maksimal 4 keahlian per mekanik." |
| `keahlian.*` | `string`, `min:3`, `max:20`, `regex:ValidasiNama::POLA`, wajib ada huruf, `distinct` | "Keahlian minimal 3 karakter." / "Keahlian maksimal 20 karakter." / "Keahlian hanya boleh berisi huruf, angka, spasi, dan tanda baca wajar." / "Keahlian :input dipilih dua kali." |

   Aturan karakter sama dengan sekarang, supaya `kaki-kaki` dan `body & cat` tetap sah.
   `distinct` dijalankan setelah huruf kecil, karena indeks `UNIQUE` di MySQL
   (`utf8mb4_unicode_ci`) tidak peka huruf besar sedangkan `distinct` peka. Tanpa langkah 2,
   "Mesin" dan "mesin" lolos validasi lalu jatuh jadi error 500.
4. **Cek aturan lain** yang sudah ada (nonaktif saat bertugas). Gagal berarti tidak ada
   yang tersimpan (B6).
5. **Simpan dalam `DB::transaction`**: kunci baris mekanik dengan `lockForUpdate()`,
   perbarui kolom mekanik, hapus keahlian lama, buat keahlian baru. Ganti seluruh isi,
   bukan tambah sebagian, jadi request yang sama dikirim dua kali menghasilkan isi yang sama.

## 7. Dampak ke file

| File | Perubahan |
|---|---|
| `app/Http/Controllers/Admin/MekanikController.php` | `store`/`update` mengikuti bagian 6. Pencarian `q` (baris 40) dan filter keahlian (baris 43) memakai `whereHas('keahlian', ...)`. `saranSpesialis()` jadi `kosakataKeahlian()`, dibaca dari pivot milik mekanik yang belum dihapus (B5), bukan `withTrashed()` |
| `app/Models/Mekanik.php` | Hapus `spesialis` dari `Fillable`, tambah `keahlian()` dan `labelKeahlian()` |
| `app/Models/MekanikKeahlian.php` | Baru |
| `app/Http/Resources/Api/V1/PengerjaanResource.php` | `spesialis` = keahlian pertama (null bila tidak ada), tambah `keahlian` array |
| `resources/views/mekanik/index.blade.php` | Tampilan kartu (baris 202) dan tabel (baris 420) memakai `labelKeahlian()`; `data-keahlian` berisi JSON; filter "Semua keahlian" |
| `resources/views/mekanik/modal-tambah-mekanik.blade.php`, `modal-edit-mekanik.blade.php` | Input tunggal diganti kotak centang ditambah "Keahlian lain" |
| `resources/views/mekanik/datalist-spesialis.blade.php` | Dihapus, digantikan daftar centang |
| `resources/views/dashboard/modal-proses.blade.php` (baris 71 dan centang pembantu), `dashboard/penugasan-mekanik.blade.php` (baris 35), `pesanan/detail-pengerjaan.blade.php` (baris 53 dan 124) | `ucfirst($m->spesialis)` jadi `labelKeahlian()` |
| `resources/js/app.js` | Prefill form edit dari `data-keahlian` (baris 1259 sampai 1281); batas 4 centang |
| `database/seeders/MekanikSeeder.php` | Isi pivot |
| `database/seeders/PesananSeeder.php` | `where('spesialis', ...)` (baris 67, 86, 109, 135, 194) jadi `whereHas('keahlian', ...)` |

Test yang menyentuh `spesialis` ada **19 file**: `DuplikatMasterTest`,
`MekanikValidasiTest`, `ValidasiMasterDataTest`, `DeadlineIntegrationTest`,
`TampilanPerRoleTest`, `LaporanTest`, `SlotOtomatisTest`, `PesananKedaluwarsaTest`,
`KedatanganPelangganTest`, `MasterDataCrudTest`, `SlotFilterTest`, `SlotWaktuTest`,
`SlotKapasitasJamTest`, `MekanikPenugasanTest`, `DeadlineTestCase`,
`DeadlineSaatTerimaTest`, `SlotGateTest`, `ReportTest`, `PesananBookingTest`.
Sebelum commit: `grep -rn spesialis app resources database tests` hanya boleh menyisakan
migration lama, `PengerjaanResource`, dan migration baru.

## 8. Tampilan: state per komponen dan skala UI

### 8.1 Form tambah atau ubah mekanik

| State | Yang tampil |
|---|---|
| Kosakata kosong (database baru, belum ada mekanik) | Tidak ada centang; kolom "Keahlian lain" wajib diisi |
| Normal | Centang untuk setiap keahlian di kosakata, lalu kolom "Keahlian lain" |
| Sudah 4 dipilih | Centang lain dan "Keahlian lain" nonaktif, teks "Maksimal 4 keahlian" |
| Ubah mekanik | Centang terisi sesuai keahliannya |
| Mekanik lama tanpa keahlian (lihat bagian 9 baris M2) | Tidak ada yang tercentang, pesan "Mekanik ini belum punya keahlian. Pilih minimal satu." |
| Gagal validasi | Pesan per kolom di bawah daftar keahlian, isian tidak hilang |
| Form versi lama | Toast gagal "Halaman ini versi lama. Muat ulang halaman lalu simpan lagi." |

### 8.2 Halaman Mekanik

| State | Yang tampil |
|---|---|
| Normal | Kolom "Keahlian": "Mesin, Kelistrikan", dipotong dengan `truncate` dan `title` berisi teks lengkap |
| Mekanik tanpa keahlian | Label kuning "Belum ada keahlian" |
| Filter keahlian tanpa hasil (termasuk URL lama berisi keahlian yang sudah tidak ada) | Keadaan kosong "Tidak ada mekanik dengan keahlian Ac mobil", bukan error |
| Cari "listrik" | Mekanik dengan keahlian "kelistrikan" ikut muncul |

### 8.3 Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Pilih keahlian di form | Kosakata 4 sampai 8, dipilih 1 sampai 4 | Kotak centang dan satu kolom teks | Semua pilihan terlihat sekaligus tanpa mengetik. Bila kosakata lebih dari 12, ganti ke dropdown dengan kotak cari |
| Filter keahlian di halaman Mekanik | 4 sampai 8 | `<select>` biasa | Datanya sedikit dan tidak tumbuh cepat |
| Kolom keahlian di tabel | 2 sampai 10 mekanik | Teks dipotong dengan `title` | Kolom sempit |
| Pilih mekanik saat terima pesanan | 2 sampai 10 mekanik aktif | `<select>` dan centang yang sudah ada, label ditambah keahlian | Tidak berubah selain label |

## 9. Exception flow

Status: `ditangani` (ada aturan dan test), `sengaja` (perilaku yang dipilih, punya
alasan), `ditunda: alasan`.

**Input form**

| # | Skenario | Perilaku sistem | Status |
|---|---|---|---|
| I1 | Tidak ada keahlian dipilih | 422 "Pilih minimal satu keahlian mekanik." | ditangani |
| I2 | Lebih dari 4 keahlian (lewat request langsung, karena tampilan membatasi) | 422 "Maksimal 4 keahlian per mekanik." | ditangani |
| I3 | Keahlian sama dipilih dua kali, termasuk beda huruf besar atau spasi ("Mesin" dan " mesin") | Dirapikan lalu 422 "Keahlian mesin dipilih dua kali." Tidak pernah sampai error 500 dari indeks unik | ditangani |
| I4 | "Keahlian lain" yang ternyata sudah ada ("Kaki Kaki" padahal ada "kaki-kaki") | Memakai ejaan yang ada (B1), tidak membuat keahlian kembar | ditangani |
| I5 | Keahlian berisi simbol atau skrip (`<script>`) | 422 dengan pesan karakter, isian lain tetap | ditangani |
| I6 | Keahlian hanya angka ("123") atau 2 huruf | 422, wajib ada huruf dan minimal 3 karakter | ditangani |
| I7 | Sinonim ("listrik" dan "kelistrikan") | Tersimpan sebagai dua keahlian berbeda; admin melihat keduanya di kosakata dan bisa merapikan lewat ubah mekanik | sengaja: sistem tidak bisa menebak sinonim; daftar centang membuat admin memilih yang ada lebih dulu |
| I8 | Klik Simpan dua kali | Request kedua menghasilkan isi yang sama karena simpan mengganti seluruh isi | ditangani |

**Bersamaan dan urutan aksi**

| # | Skenario | Perilaku sistem | Status |
|---|---|---|---|
| C1 | Dua admin menyimpan keahlian mekanik yang sama hampir bersamaan | Baris mekanik dikunci; yang kedua menunggu lalu menimpa. Tidak ada baris ganda atau deadlock | ditangani |
| C2 | Admin A membuka form, admin B menyimpan, lalu A menyimpan data lama | Simpanan A menang dan perubahan B tertimpa | sengaja: data master jarang diubah dua orang sekaligus; berbeda dengan deadline pesanan yang memakai versi |
| C3 | Ubah keahlian sekaligus menonaktifkan mekanik yang masih bertugas | Seluruh perubahan ditolak dengan pesan bertugas yang sudah ada; keahlian tidak tersimpan sebagian (B6) | ditangani |

**Siklus hidup mekanik**

| # | Skenario | Perilaku sistem | Status |
|---|---|---|---|
| M1 | Mekanik dinonaktifkan | Keahlian tetap tersimpan dan tetap masuk kosakata (B5); mekanik tidak muncul di pilihan penugasan | ditangani |
| M2 | Mekanik lama tanpa keahlian (spesialis kosong saat migrasi) | Label "Belum ada keahlian"; tetap bisa ditugaskan; saat diubah, admin wajib memilih minimal satu | ditangani |
| M3 | Mekanik dihapus (soft delete), termasuk lewat aksi massal | Keahlian tidak dihapus, riwayat pengerjaan tetap menampilkan keahliannya (B3); keahliannya keluar dari kosakata bila tidak dimiliki mekanik lain (B5) | ditangani |
| M4 | Mekanik baru memakai nama mekanik yang sudah dihapus | Boleh (aturan yang sudah ada); keahliannya terpisah dari mekanik lama | ditangani |
| M5 | Keahlian dihapus dari mekanik yang sedang mengerjakan pesanan | Boleh; penugasan tidak bergantung pada keahlian (B4) | sengaja |
| M6 | Ganti nama satu keahlian untuk semua mekanik sekaligus ("body & cat" jadi "body repair") | Tidak ada aksi khusus; admin mengubah per mekanik | ditunda: mekanik hanya 2 sampai 10 orang, aksi ganti nama massal butuh halaman baru |

**Penugasan dan tampilan lain**

| # | Skenario | Perilaku sistem | Status |
|---|---|---|---|
| P1 | Admin menugaskan mekanik yang keahliannya tidak sesuai kategori layanan | Diizinkan (B4); mekanik yang cocok diberi tanda "Cocok" di modal terima (bagian 11) | sengaja |
| P2 | Filter keahlian dari URL lama yang keahliannya sudah tidak ada | Keadaan kosong, bukan error | ditangani |
| P3 | Pemilik membuka halaman Mekanik atau mengirim request ubah | Tombol ubah tidak tampil; request langsung 403 (B7) | ditangani |

**Migrasi, deploy, dan aplikasi mobile**

| # | Skenario | Perilaku sistem | Status |
|---|---|---|---|
| D1 | Data lama berisi "Mesin" dan "mesin" pada mekanik berbeda | Keduanya jadi `mesin`, satu keahlian di kosakata | ditangani |
| D2 | Data lama `spesialis` kosong atau hanya spasi | Dilewati, mekanik masuk kasus M2 | ditangani |
| D3 | Salin data gagal di tengah | Satu pernyataan `INSERT ... SELECT`: tidak ada salinan setengah | ditangani |
| D4 | Admin masih membuka halaman lama saat deploy | 422 "Halaman ini versi lama. Muat ulang halaman lalu simpan lagi." | ditangani |
| D5 | Aplikasi mobile versi lama membaca `spesialis` | Tetap string keahlian pertama; null bila mekanik tanpa keahlian, dan model mobile sudah menerima null | ditangani |
| D6 | Rollback setelah admin menambah keahlian kedua | Kolom `spesialis` diisi keahlian pertama; keahlian lain hilang dari kolom lama (pivot tetap ada bila hanya file 2 yang di-rollback) | sengaja: backup `mysqldump` wajib sebelum migrate |

## 10. Rencana test

Semua test baru ditulis lebih dulu dan harus gagal sebelum implementasi.

| Test | Yang dibuktikan |
|---|---|
| `MekanikMultiKeahlianTest` | Simpan 2 keahlian jadi 2 baris; kosong ditolak (I1); lebih dari 4 ditolak (I2) |
| `MekanikMultiKeahlianTest` | "Mesin" dan " mesin" ditolak 422 dengan pesan dobel, bukan error database (I3). SQLite tidak meniru indeks MySQL yang tidak peka huruf, jadi test membuktikan perapian di aplikasi |
| `MekanikMultiKeahlianTest` | "Kaki Kaki" memakai ejaan `kaki-kaki` yang ada (I4); `body & cat` tetap sah |
| `MekanikMultiKeahlianTest` | Ubah mekanik mengganti seluruh keahlian; kirim dua kali hasilnya sama (I8) |
| `MekanikMultiKeahlianTest` | Nonaktif saat bertugas ditolak dan keahlian tidak berubah (C3) |
| `MekanikMultiKeahlianTest` | Form lama berisi `spesialis` ditolak dengan pesan muat ulang (D4) |
| `MekanikMultiKeahlianTest` | Soft delete tidak menghapus keahlian; kosakata tidak lagi memuat keahlian mekanik terhapus (M3, B5) |
| `MekanikMultiKeahlianTest` | Filter dan pencarian "listrik" menemukan mekanik dengan keahlian kedua `kelistrikan`; filter keahlian yang tidak ada menghasilkan keadaan kosong (P2) |
| `MekanikMultiKeahlianTest` | Pemilik mendapat 403 (P3) |
| `PengerjaanResourceTest` | `spesialis` = keahlian pertama; null bila tanpa keahlian; `keahlian` array lengkap (D5) |
| Migration test | Data "Mesin"/"mesin"/kosong tersalin sesuai D1 dan D2 |

## 11. Tanda "Cocok" saat menerima pesanan (dibuat 1 November 2026)

Di modal terima, mekanik yang keahliannya sama dengan kategori layanan pesanan diberi
tanda: di pilihan penanggung jawab tertulis "· Cocok: Kelistrikan", di kotak centang
pembantu muncul pil "Cocok" dengan nama keahlian di tooltip. Hanya penanda, tidak
memblokir (B4). Kategori `perawatan rutin` tidak dihitung karena bisa dikerjakan siapa saja
(`Pesanan::kategoriKeahlian()`). Pesanan tanpa layanan atau mekanik tanpa keahlian tidak
memberi tanda. Ini menjawab pertanyaan "keahlian dipakai untuk apa".

## 12. Bukti visual yang wajib sebelum disebut selesai

Dibuka di panel web lewat browser dengan data MySQL lokal, screenshot disimpan:

1. Tambah mekanik dengan 2 keahlian, lalu tabel menampilkan "Mesin, Kelistrikan".
2. Ubah mekanik: centang terisi, ganti keahlian, simpan.
3. Setiap pesan gagal: kosong, dobel beda huruf, simbol, lebih dari 4 (lewat request), form lama.
4. Batas 4 centang di tampilan.
5. Filter dan pencarian keahlian kedua; filter tanpa hasil.
6. Modal terima pesanan dan detail pengerjaan menampilkan label keahlian.
7. Akun pemilik: tidak ada tombol ubah.
8. Aplikasi mobile: detail pesanan tetap terbuka normal dengan backend baru.

## 13. Risiko dan rollback

| Risiko | Mitigasi |
|---|---|
| Ada kode yang masih menulis `spesialis` | `grep` di bagian 7 sebelum commit; 19 file test disesuaikan |
| Indeks unik MySQL menolak data yang lolos validasi | Perapian huruf kecil sebelum validasi (bagian 6 langkah 2) |
| Data hilang saat rollback | `mysqldump` sebelum `migrate`; D6 |
| Server lupa `npm run build` | Form baru tidak muncul; D4 menjaga request lama tetap ditolak dengan jelas |

Rollback: `php artisan migrate:rollback --step=2`, lalu `git revert` commit implementasi.

## 14. Pertanyaan dosen yang mungkin muncul

| Pertanyaan | Jawaban singkat |
|---|---|
| Kenapa tidak dibuat tabel master keahlian? | Keahliannya 4 sampai 8 macam. Aturan nama tidak boleh dobel dijaga dengan perapian dan pencocokan (B1); tabel master menambah halaman CRUD tanpa manfaat di skala ini |
| Bagaimana kalau admin menulis "Mesin" dan "mesin"? | Dianggap sama, ditolak sebagai dobel atau memakai ejaan yang ada (I3, I4) |
| Kenapa mekanik boleh ditugaskan di luar keahliannya? | Di bengkel kecil mekanik serba bisa; sistem memberi informasi, admin yang memutuskan (B4) |
| Kalau mekanik dihapus, riwayatnya hilang? | Tidak, hapus mekanik adalah soft delete (M3) |
| Kalau dua admin mengubah bersamaan? | Baris dikunci, tidak ada data ganda; perubahan terakhir menang (C1, C2) |
| Kenapa pilihan keahlian pakai kotak centang, bukan dropdown dengan pencarian? | Datanya 4 sampai 8 dan tidak tumbuh cepat; semua terlihat sekaligus. Batas pindah ke pencarian ditulis di bagian 8.3 |

## 15. Riwayat dokumen

| Tanggal | Perubahan |
|---|---|
| 2026-10-30 | Draft awal (Alif) |
| 2026-10-31 | Revisi setelah review ucil: filter dan pencarian halaman Mekanik masuk dampak; perapian huruf kecil sebelum `distinct`; aturan karakter tetap `ValidasiNama::POLA`; daftar test 19 file; urutan keahlian pertama; kunci baris; `down()` nullable; `VARCHAR(50)`; salin data satu pernyataan; input kotak centang; istilah "Keahlian"; aturan bisnis B1 sampai B7; state tampilan; exception flow lengkap; bukti visual; pertanyaan dosen |
