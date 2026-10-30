# Rancangan: Mekanik multi-keahlian (tabel pivot)

Status: **draft, menunggu ACC ucil**. Belum ada kode yang diubah.
Task Notion: "Mekanik: multi-Role. Mekanik tidak hanya memiliki satu keahlian".

## 1. Masalah

`tb_mekanik.spesialis` hanya menyimpan **satu** nilai (`varchar(50)`), padahal satu
mekanik bisa menguasai beberapa bidang (mis. mesin + kelistrikan). Sistem sekarang
tidak bisa menyimpan fakta itu, sehingga penugasan mekanik tidak bisa disaring per
keahlian kalau nanti dibutuhkan.

## 2. Keputusan yang perlu di-ACC ucil

| # | Keputusan | Rekomendasi | Alasan |
|---|---|---|---|
| 1 | Bentuk penyimpanan | **Tabel pivot** `tb_mekanik_keahlian`, bukan kolom JSON | Bisa di-`JOIN`, bisa `UNIQUE`, mudah dibaca pemula, sesuai dokumentasi Laravel |
| 2 | Tabel master keahlian | **Tidak dibuat**. Pivot menyimpan nama keahlian (varchar) | Menghindari 1 tabel + 1 halaman CRUD baru. Isi saran diambil dari data yang sudah pernah dipakai |
| 3 | Kolom `spesialis` lama | **Dihapus** setelah data disalin ke pivot | Kalau dibiarkan, ada dua sumber kebenaran yang bisa berbeda |
| 4 | Kontrak API `spesialis` | `spesialis` tetap ada (keahlian pertama), tambah `keahlian[]` | Aplikasi mobile tidak langsung rusak saat web berubah |
| 5 | Database | **Tetap MySQL** | Lihat bagian 8 |

Kalau ucil setuju, lanjut implementasi. Kalau tidak, dokumen ini yang jadi acuan
perubahan.

## 3. Skema database (MySQL)

### 3.1 Tabel baru

```
tb_mekanik_keahlian
├── id_mekanik_keahlian  BIGINT UNSIGNED  PK AUTO_INCREMENT
├── id_mekanik           BIGINT UNSIGNED  FK -> tb_mekanik.id_mekanik (ON DELETE CASCADE)
├── keahlian             VARCHAR(30)      NOT NULL
├── created_at, updated_at
└── UNIQUE (id_mekanik, keahlian)          -- satu mekanik tidak boleh dobel keahlian
    INDEX  (keahlian)                      -- untuk menyaring mekanik per keahlian
```

Nama tabel mengikuti gaya yang sudah ada (`tb_` + nama domain), dan nama kolom
memakai bahasa Indonesia seperti `id_mekanik`, `nama`, `spesialis`.

Catatan: `ON DELETE CASCADE` hanya terpicu pada hapus permanen. Model `Mekanik`
memakai `SoftDeletes`, jadi menghapus mekanik dari panel **tidak** menghapus
baris pivot — riwayat tetap utuh.

### 3.2 Migrasi (2 file, urut)

**File 1 — `create_tb_mekanik_keahlian_table`**

```php
Schema::create('tb_mekanik_keahlian', function (Blueprint $table) {
    $table->id('id_mekanik_keahlian');
    $table->unsignedBigInteger('id_mekanik');
    $table->string('keahlian', 30);
    $table->timestamps();

    $table->foreign('id_mekanik')->references('id_mekanik')->on('tb_mekanik')->cascadeOnDelete();
    $table->unique(['id_mekanik', 'keahlian']);
    $table->index('keahlian');
});

// Salin data lama: satu baris pivot untuk setiap spesialis yang sudah ada.
DB::table('tb_mekanik')->select('id_mekanik', 'spesialis')->orderBy('id_mekanik')
    ->each(function ($baris) {
        $keahlian = trim(mb_strtolower((string) $baris->spesialis));
        if ($keahlian !== '') {
            DB::table('tb_mekanik_keahlian')->insert([
                'id_mekanik' => $baris->id_mekanik,
                'keahlian' => $keahlian,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    });
```

**File 2 — `drop_spesialis_from_tb_mekanik_table`**

```php
Schema::table('tb_mekanik', function (Blueprint $table) {
    $table->dropColumn('spesialis');
});
```

Dipisah dua file supaya `php artisan migrate:rollback` bisa mengembalikan kolom
lama tanpa menghapus pivot secara tidak sengaja. `down()` file 2 membuat ulang
kolom `spesialis` dan mengisinya dari keahlian pertama.

### 3.3 Hasil akhir

```
tb_mekanik            tb_mekanik_keahlian
id_mekanik  nama      id_mekanik  keahlian
1           Andi      1           mesin
                       1           kelistrikan
2           Joko      2           kaki-kaki
```

## 4. Model dan relasi

```php
// app/Models/Mekanik.php
public function keahlian(): HasMany
{
    return $this->hasMany(MekanikKeahlian::class, 'id_mekanik', 'id_mekanik');
}

/** Label keahlian untuk ditampilkan, mis. "Mesin, Kelistrikan". */
public function labelKeahlian(): string
{
    return $this->keahlian->pluck('keahlian')->map(fn ($k) => ucfirst($k))->join(', ');
}
```

```php
// app/Models/MekanikKeahlian.php
#[Fillable(['id_mekanik', 'keahlian'])]
class MekanikKeahlian extends Model
{
    protected $table = 'tb_mekanik_keahlian';
    protected $primaryKey = 'id_mekanik_keahlian';

    public function mekanik(): BelongsTo
    {
        return $this->belongsTo(Mekanik::class, 'id_mekanik', 'id_mekanik');
    }
}
```

Eager loading wajib di daftar mekanik: `Mekanik::with('keahlian')` supaya tidak
N+1 saat tabel 20+ baris.

## 5. Dampak ke file yang sudah ada

| File | Perubahan |
|---|---|
| `app/Http/Controllers/Admin/MekanikController.php` | Validasi `keahlian` jadi array (min 1, maks 4, tiap nilai 3–20 huruf); simpan pivot di `DB::transaction`; `saranSpesialis()` baca distinct `keahlian` |
| `resources/views/mekanik/modal-tambah-mekanik.blade.php` | Input tunggal → combobox multi-pilih (tag) |
| `resources/views/mekanik/modal-edit-mekanik.blade.php` | Sama, terisi keahlian yang ada |
| `resources/views/mekanik/index.blade.php` | Kolom "Spesialis" → tampil `labelKeahlian()`, `data-keahlian` untuk prefill |
| `resources/views/mekanik/datalist-spesialis.blade.php` | Sumber saran dari pivot |
| `resources/views/dashboard/penugasan-mekanik.blade.php`, `modal-proses.blade.php`, `pesanan/detail-pengerjaan.blade.php` | `ucfirst($m->spesialis)` → `labelKeahlian()` |
| `app/Http/Resources/Api/V1/PengerjaanResource.php` | `spesialis` = keahlian pertama, tambah `keahlian` array |
| `database/seeders/MekanikSeeder.php` | Isi pivot, bukan kolom `spesialis` |
| `database/seeders/PesananSeeder.php` | `where('spesialis', ...)` → `whereHas('keahlian', ...)` |
| `resources/js/app.js` | Prefill form edit membaca array, bukan string |
| Test mekanik & seeder | Factory/helper `Mekanik::create([...])` masih menulis `spesialis` → wajib disesuaikan |

Daftar test yang menyentuh `spesialis` (13 file): `MekanikValidasiTest`,
`MasterDataCrudTest`, `DuplikatMasterTest`, `MekanikTest`, `MekanikPenugasanTest`,
`KedatanganPelangganTest`, `PesananKedaluwarsaTest`, `SlotFilterTest`,
`SlotKapasitasJamTest`, `SlotOtomatisTest`, `SlotWaktuTest`, `TampilanPerRoleTest`,
`DeadlineTestCase`, `PesananBookingTest`, `ReportTest`, `SlotGateTest`.

## 6. Tampilan (skala UI)

| Komponen | Jumlah data realistis | Pilihan UI | Alasan |
|---|---|---|---|
| Input keahlian di form mekanik | 1–4 per mekanik, saran < 10 nilai | Combobox multi-pilih (tag) + saran dari data lama | Satu mekanik bisa >1 keahlian; tidak perlu CRUD master |
| Kolom keahlian di tabel mekanik | 10–50 mekanik | Teks "Mesin, Kelistrikan" dengan `truncate` + `title` | Kolom tabel sempit |
| Daftar mekanik saat penugasan | s/d 50 mekanik | Tetap `<select>` + searchable bila >20 | Sudah ada, hanya label berubah |

## 7. Rencana test

| Test | Yang dibuktikan |
|---|---|
| `MekanikMultiKeahlianTest` | Simpan 2 keahlian → 2 baris pivot; keahlian dobel ditolak; array kosong ditolak; keahlian >4 ditolak |
| `MekanikMultiKeahlianTest` | Update mekanik mengganti keahlian (baris lama dihapus, baru dibuat) |
| `MekanikMultiKeahlianTest` | Soft delete mekanik tidak menghapus pivot |
| `MekanikValidasiTest` (disesuaikan) | Pesan validasi Indonesia tetap muncul |
| `PengerjaanResourceTest` | `spesialis` = keahlian pertama, `keahlian` = array lengkap |

## 8. Rekomendasi database: tetap MySQL

**Ya, tetap MySQL.** Alasan:

1. **Pivot tabel adalah relasi biasa.** Hanya butuh `FOREIGN KEY` + `UNIQUE`, dua-
   duanya didukung penuh MySQL (InnoDB). Tidak ada fitur MySQL yang jadi beban.
2. **Tidak memakai kolom JSON.** JSON di MySQL 5.7+ memang bisa, tetapi di Laravel
   jadi `cast` array yang tidak bisa di-`JOIN`, tidak bisa di-`UNIQUE`, dan lebih
   sulit dijelaskan ke pemula. Pivot menjawab "mekanik mana yang bisa mesin" dengan
   query biasa.
3. **Data demo sudah di MySQL.** Seeder, screenshot, dan presentasi memakai MySQL
   lokal; pindah engine hanya menambah risiko tanpa manfaat.
4. **Test tetap di SQLite `:memory:`.** Tidak ada perubahan; penegakan FK di SQLite
   tidak aktif, jadi test tetap harus menguji aturan di lapisan aplikasi (validasi),
   bukan mengandalkan database.
5. **Satu-satunya alasan pindah** adalah kalau nanti butuh full-text search atau
   pencarian JSON — kebutuhan proyek ini tidak sampai ke sana.

Yang **tidak** disarankan: menyimpan keahlian sebagai string dipisah koma
(`"mesin,kelistrikan"`) di satu kolom. Cepat ditulis, tetapi menyulitkan pencarian,
rawan spasi ganda, dan tidak bisa di-`UNIQUE`.

## 9. Exception flow (wajib per CLAUDE.md)

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Form dikirim tanpa keahlian | Ditolak 422, pesan "Pilih minimal satu keahlian mekanik." | ditangani |
| Keahlian sama dikirim dua kali | Ditolak 422 sebelum insert (validasi `distinct`) | ditangani |
| Dua admin mengubah mekanik bersamaan | `DB::transaction` + hapus-lalu-insert; perubahan terakhir menang, tidak ada baris ganda | ditangani |
| Mekanik dinonaktifkan | Keahlian tetap tersimpan, hanya `aktif=false` | ditangani |
| Mekanik di-soft-delete | Pivot tetap ada, riwayat pengerjaan tetap terbaca | ditangani |
| Data lama `spesialis` kosong | Migrasi melewati baris itu, tidak error | ditangani |
| Keahlian baru di luar saran | Diterima (validasi huruf 3–20), masuk saran berikutnya | ditangani |
| Mobile membaca `spesialis` lama | Tetap string keahlian pertama | ditangani |

## 10. Risiko dan rollback

| Risiko | Mitigasi |
|---|---|
| Test/seeder lain masih menulis `spesialis` | `grep -rn "spesialis"` sebelum commit; semua 16 file di bagian 5 disesuaikan |
| Data keahlian hilang saat rollback | `down()` file 2 mengisi ulang `spesialis` dari keahlian pertama |
| Mobile menampilkan array di kolom teks | `spesialis` tetap string; `keahlian` array hanya tambahan |
| Migration dijalankan di DB demo tanpa backup | `mysqldump` dulu sebelum `migrate` |

Rollback: `php artisan migrate:rollback --step=2` lalu `git revert`.

## 11. Pertanyaan untuk ucil

1. Setuju pivot `tb_mekanik_keahlian` tanpa tabel master keahlian?
2. Setuju kolom `spesialis` dihapus setelah data disalin (bukan dibiarkan)?
3. Untuk mobile: cukup `spesialis` tetap ada + `keahlian[]` baru, atau mobile ikut
   diubah di rilis yang sama?
4. Batas maksimal keahlian per mekanik: 4 cukup, atau tanpa batas?

Kalau nomor 1–2 di-ACC, implementasi bisa mulai; nomor 3–4 bisa diputuskan sambil
jalan.
