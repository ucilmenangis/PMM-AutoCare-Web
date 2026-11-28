# PRD Ekspor PDF Laporan Bengkel dan Perluasan Isi Laporan

Disusun 25 November 2026. Web: Alif. Mobile: tidak berubah. Menunggu ACC ucil sebelum dikerjakan.
Halaman laporan yang sudah ada ditambah unduhan PDF memakai `barryvdh/laravel-dompdf`, isinya
diperluas, dan aksesnya dipersempit ke pemilik bengkel saja.

## 1. Masalah

- Laporan hanya bisa dilihat di layar. Pemilik tidak bisa menyimpan atau membagikan laporan
  bulanan dalam bentuk file.
- Isi laporan belum mencakup stok dan pemakaian sparepart, juga belum ada kinerja per mekanik.
  Yang ada baru total produktivitas gabungan.
- Halaman berisi angka keuangan (pendapatan, rasio non-tunai) bisa dibuka semua admin, padahal
  pemiliklah yang membutuhkan laporan.

## 2. Alur

```mermaid
flowchart LR
  P[Pemilik buka Laporan] --> F[Pilih rentang tanggal]
  F --> V[Lihat laporan di layar]
  V --> D[Klik Unduh PDF]
  D --> C{Rentang valid?}
  C -->|ya, maksimal 5 bulan| PDF[File PDF terunduh]
  C -->|tidak| E[Kembali ke halaman laporan dengan pesan galat]
```

## 3. Aturan yang tetap

- Pendapatan dihitung dari pembayaran berstatus lunas menurut tanggal bayar, bukan tanggal pesan.
- Jumlah pesanan per status dihitung dari tanggal pesan.
- Satu pesanan yang dikerjakan tim tetap dihitung satu untuk total produktivitas.
- Halaman laporan menerima rentang maksimal 366 hari dan tidak boleh di masa depan
  (`ReportService::masalahRentang()`).
- Hanya detail jasa dan sparepart berstatus `disetujui` yang masuk tagihan
  (scope `disetujui()`).
- Halaman laporan tidak me-redirect saat filter ditolak; pesan tampil di halaman yang sama.

## 4. Aturan baru

### 4.1 Akses khusus pemilik

- `/admin/laporan` dan `/admin/laporan/pdf` hanya untuk role `pemilik`.
- Admin yang membuka URL langsung mendapat 403 dengan pesan "Hanya pemilik bengkel yang boleh
  membuka laporan."
- Menu Laporan di sidebar tidak tampil untuk admin.
- Tidak ada role baru. `pelanggan` tetap tidak bisa masuk panel sama sekali.

### 4.2 Rentang PDF maksimal 5 bulan kalender

- Halaman web tetap menerima sampai 366 hari. Batas 5 bulan hanya berlaku untuk PDF.
- Aturan dihitung per bulan kalender: bulan tanggal mulai dan bulan tanggal akhir tidak boleh
  berselisih lebih dari 4. Contoh diterima: 1 Juni sampai 31 Oktober. Contoh ditolak:
  1 Juni sampai 1 November.
- Bila rentang melebihi batas, tombol Unduh PDF nonaktif dengan keterangan satu baris
  "PDF maksimal 5 bulan. Perkecil rentang tanggal."
- Bila URL PDF dipanggil langsung dengan rentang lebih dari 5 bulan, sistem mengembalikan
  pesan galat yang sama di halaman laporan dan tidak membuat file.
- Konstanta `ReportService::RENTANG_PDF_MAKS_BULAN = 5`, dipakai controller dan view.

### 4.3 Perilaku PDF saat rentang tidak valid atau kosong

- Rentang tidak valid (format salah, mulai setelah selesai, di masa depan, lebih dari 366 hari,
  atau lebih dari 5 bulan): redirect ke halaman laporan dengan pesan galat yang sama seperti
  halaman web. Tidak ada file PDF yang terbit.
- Rentang valid tetapi tidak ada data: PDF tetap terbit, setiap bagian menampilkan baris
  "Belum ada data pada periode ini."

### 4.4 Isi laporan yang diperluas

| Bagian | Isi | Sumber |
|---|---|---|
| Ringkasan | Pesanan masuk, pendapatan, mulai dikerjakan, rasio non-tunai | `transaksi()`, `produktivitas()`, `rasioNonTunai()` |
| Pesanan per status | Jumlah pesanan tiap status, selesai dengan catatan, garansi, bukan garansi | `transaksi()['ringkasan']` |
| Pembayaran per jenis | Jumlah transaksi dan nominal per tunai, transfer, garansi | `rasioNonTunai()['ringkasan']` |
| Rincian harian | Tanggal, pesanan, mulai dikerjakan, transaksi lunas, pendapatan, non-tunai | `harian` di controller |
| Stok dan pemakaian sparepart | Total item, habis, menipis, unit dan nilai terpakai; tabel pemakaian; tabel stok kritis | method baru `stokSparepart()` |
| Kinerja mekanik | Per mekanik: jumlah pesanan, selesai, sebagai penanggung jawab, total jam, rata-rata, sedang berjalan | method baru `kinerjaMekanik()` |
| Catatan metodologi | Satu paragraf pendek di kaki PDF | — |

Grafik Chart.js tidak dicetak di PDF. Canvas tidak bisa dirender dompdf, dan PDF memakai tabel
sebagai gantinya. Halaman web tetap menampilkan grafik.

### 4.5 Format PDF, nama file, dan nomor halaman

> Ukuran kertas, margin, tipografi, dan susunan kolom mengikuti
> `.docs/PRD_REVISI_TAMPILAN_PDF_LAPORAN.md` (A4 portrait). Bagian ini hanya mengatur isi, nama
> file, dan perilaku.

- Font `DejaVu Sans` (bawaan dompdf, aman untuk teks Indonesia).
- Kop di setiap halaman: nama bengkel, judul laporan, periode, waktu dibuat, nama pemilik yang
  mengunduh.
- Kaki di setiap halaman: satu kalimat metodologi pendapatan.
- Nomor halaman "Halaman X dari Y" di kanan bawah, ditulis lewat `page_text()` setelah
  `render()` karena dompdf tidak mendukung CSS `counter(page)`.
- Nama file: `laporan-bengkel-YYYYMMDD-YYYYMMDD.pdf`. Contoh:
  `laporan-bengkel-20260901-20260930.pdf`.
- Respons unduhan: `Content-Type: application/pdf`, `Content-Disposition: attachment`.
- Header tabel berulang di halaman berikutnya (`thead { display: table-header-group; }`), baris
  tidak terpotong (`tr { page-break-inside: avoid; }`).

### 4.6 Definisi metrik stok dan kinerja mekanik

Stok dan pemakaian:

- Pemakaian dihitung dari `tb_detail_sparepart` berstatus `disetujui`, dikelompokkan menurut
  `created_at` di dalam rentang. Baris `menunggu` dan `ditolak` tidak dihitung.
- Sparepart yang ditanggung bengkel tetap menambah jumlah unit, tetapi subtotalnya Rp 0 sehingga
  tidak menambah nilai pemakaian.
- Tidak ada riwayat stok. Kolom `stok` adalah keadaan saat laporan dibuat, bukan stok akhir
  periode.
- Status stok: `habis` bila `stok = 0`, `menipis` bila `0 < stok <= stok_minimal`, selain itu
  `aman`. Daftar stok kritis hanya memuat `stok <= stok_minimal`, maksimal 20 baris.

Kinerja mekanik:

- Sumber `tb_pengerjaan` digabung `tb_mekanik` dan `tb_pesanan`, hanya baris dengan `waktu_mulai`
  di dalam rentang. Sama dengan dasar `produktivitas()`.
- Satu pesanan yang dikerjakan tim dihitung **satu untuk setiap mekanik** yang terlibat. Karena
  itu jumlah pesanan per mekanik bisa lebih besar dari `total_pesanan_unik` di ringkasan. Aturan
  ini ditulis di catatan kaki PDF agar tidak terbaca sebagai salah hitung.
- Mekanik yang sudah dihapus (soft delete) tetap muncul dengan label "(dihapus)", sejalan dengan
  `Pengerjaan::mekanik()->withTrashed()`. Mekanik nonaktif diberi label "(nonaktif)".
- Durasi dihitung `waktu_selesai - waktu_mulai`. Bila `waktu_selesai` kosong tetapi `dilepas_at`
  ada, dipakai `dilepas_at - waktu_mulai`. Bila keduanya kosong, penugasan dihitung
  `sedang_berjalan` dan tidak menambah menit.
- Durasi per mekanik adalah jam-orang, bukan jam dinding.

## 5. Kontrak route dan data

| Route | Nama | Akses | Query |
|---|---|---|---|
| `GET /admin/laporan` | `admin.laporan.index` | pemilik | `mulai`, `selesai` (opsional) |
| `GET /admin/laporan/pdf` | `admin.laporan.pdf` | pemilik | `mulai`, `selesai` (opsional) |

Bentuk data baru dari `ReportService`:

```php
// stokSparepart($rentang)
[
    'periode'   => ['start' => '2026-09-01', 'end' => '2026-09-30', 'timezone' => 'Asia/Jakarta'],
    'ringkasan' => [
        'total_item' => 25, 'stok_habis' => 2, 'stok_menipis' => 4,
        'unit_terpakai' => 87, 'nilai_pemakaian' => 2450000.0,
    ],
    'pemakaian' => [
        ['nama' => 'Busi', 'satuan' => 'buah', 'jumlah_terpakai' => 12,
         'nilai_terpakai' => 300000.0, 'stok' => 8, 'stok_minimal' => 5],
    ],
    'stok_kritis' => [
        ['nama' => 'Filter Oli', 'satuan' => 'buah', 'stok' => 0,
         'stok_minimal' => 3, 'status' => 'habis'],
    ],
]

// kinerjaMekanik($rentang)
[
    'periode'   => ['start' => '2026-09-01', 'end' => '2026-09-30', 'timezone' => 'Asia/Jakarta'],
    'ringkasan' => [
        'total_mekanik' => 4, 'total_penugasan' => 30,
        'total_pesanan_unik' => 18, 'total_pesanan_selesai_unik' => 15,
        'total_menit_kerja' => 4200,
    ],
    'daftar'    => [
        ['nama' => 'Joko', 'aktif' => true, 'dihapus' => false,
         'jumlah_pesanan' => 9, 'pesanan_selesai' => 8, 'sebagai_penanggung_jawab' => 6,
         'total_menit' => 1260, 'rata_rata_menit' => 140, 'sedang_berjalan' => 1,
         'persen_selesai' => 88.89, 'terakhir_mulai' => '2026-09-28 15:10'],
    ],
]
```

## 6. Rancangan kode

### 6.1 `composer.json`

```bash
composer require barryvdh/laravel-dompdf:^3.1.2
```

Versi 3.1.2 adalah yang pertama mendukung `illuminate/support ^13.0`. Proyek memakai
`laravel/framework v13.42.0`. Syarat lain: `ext-dom` dan `ext-mbstring`. `composer.lock` ikut
di-commit. Publish config tidak wajib karena font diatur di view PDF.

### 6.2 `ReportService::stokSparepart()`

Tambahan di `app/Services/ReportService.php`:

```php
public const RENTANG_PDF_MAKS_BULAN = 5;

public function stokSparepart(array $rentang): array
{
    $pemakaian = DetailSparepart::query()
        ->disetujui()
        ->join('tb_sparepart', 'tb_sparepart.id_sparepart', '=', 'tb_detail_sparepart.id_sparepart')
        ->whereBetween('tb_detail_sparepart.created_at', [$rentang['start_utc'], $rentang['end_utc']])
        ->groupBy('tb_sparepart.id_sparepart', 'tb_sparepart.nama', 'tb_sparepart.satuan',
                  'tb_sparepart.stok', 'tb_sparepart.stok_minimal')
        ->select(['tb_sparepart.nama', 'tb_sparepart.satuan', 'tb_sparepart.stok', 'tb_sparepart.stok_minimal'])
        ->selectRaw('SUM(tb_detail_sparepart.jumlah) AS jumlah_terpakai')
        ->selectRaw('SUM(tb_detail_sparepart.subtotal) AS nilai_terpakai')
        ->orderByDesc('jumlah_terpakai')
        ->orderBy('tb_sparepart.nama')
        ->limit(10)
        ->get();
    // ... ringkasan, stok kritis, statusStok()
}
```

Helper kecil `statusStok(int $stok, int $stokMinimal): string` mengembalikan
`habis` / `menipis` / `aman`.

### 6.3 `ReportService::kinerjaMekanik()`

- Query `DB::table('tb_pengerjaan')` + join `tb_mekanik` + `tb_pesanan`, filter
  `whereNotNull('tb_pengerjaan.waktu_mulai')` dan `whereBetween(..., start_utc, end_utc)`.
- Agregasi di PHP, bukan SQL, supaya hasilnya sama di SQLite (test) dan MySQL (server) dan rumus
  durasi mudah dibaca pemula.
- Kunci tiap mekanik dengan `id_mekanik`, kumpulkan `id_pesanan` unik untuk menghitung
  `jumlah_pesanan`, dan simpan status pesanan untuk `persen_selesai`.

### 6.4 `LaporanController`

File `app/Http/Controllers/Admin/LaporanController.php`.

- Private `rentangLaporan(Request $request): array` mengembalikan `['rentang' => ..., 'galat' => ...]`.
  Isinya validasi format yang sekarang ada di `index()`, ditambah cek `masalahRentang()`.
  Perbaikan penting: `rentang()` hanya dipanggil setelah format tanggal valid, sehingga
  `?mulai=abc` tidak lagi berpotensi 500.
- Private `dataLaporan(array $rentang): array` mengembalikan `transaksi`, `produktivitas`,
  `rasioNonTunai`, `stok`, `kinerja`, `harian`, dan `rentang` (mulai, selesai, label).
- `index()` memakai kedua helper itu, lalu menambah `grafik`.
- `pdf(Request $request): Response`:
  1. Panggil `rentangLaporan()`. Bila ada galat, redirect ke `admin.laporan.index` dengan
     `withErrors()`.
  2. Cek batas 5 bulan; bila lewat, tambahkan galat dan redirect dengan cara yang sama.
  3. Ambil `dataLaporan()`, tambahkan `dibuat_pada` dan `dibuat_oleh`.
  4. `Pdf::loadView('laporan.pdf', $data)`, A4 portrait (lihat PRD revisi tampilan), font
     `DejaVu Sans`.
  5. `render()`, lalu tulis nomor halaman lewat `page_text()`, lalu `download($namaFile)`.
- PDF tidak memanggil `grafik()`.

### 6.5 Middleware `pemilik`

File baru `app/Http/Middleware/EnsureUserIsPemilik.php`:

```php
public function handle(Request $request, Closure $next): Response
{
    if ($request->user()?->role !== User::ROLE_PEMILIK) {
        abort(403, 'Hanya pemilik bengkel yang boleh membuka laporan.');
    }

    return $next($request);
}
```

Daftarkan alias `pemilik` di `bootstrap/app.php` bersama `admin`, `admin.only`, `api.role`.

### 6.6 `routes/web.php`

```php
Route::middleware('pemilik')->group(function () {
    // Laporan memuat angka keuangan: hanya pemilik, admin tidak melihat menu maupun URL-nya.
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/pdf', [LaporanController::class, 'pdf'])->name('laporan.pdf');
});
```

Grup ini tetap di dalam grup `['auth', 'admin']` yang sudah ada.

### 6.7 `sidebar.blade.php`

Setelah array `$menu`, buang entri `admin.laporan.index` bila role bukan pemilik:

```php
if (auth()->user()?->role !== User::ROLE_PEMILIK) {
    $menu = array_values(array_filter(
        $menu,
        fn (array $item): bool => $item['route'] !== 'admin.laporan.index',
    ));
}
```

### 6.8 `resources/views/laporan/pdf.blade.php`

> Gaya, ukuran kertas, margin, dan lebar kolom mengikuti
> `.docs/PRD_REVISI_TAMPILAN_PDF_LAPORAN.md`. Bagian ini hanya mengatur struktur Blade dan
> batasan dompdf.

- HTML berdiri sendiri: tanpa `<x-layout-admin>`, `@vite`, Tailwind, Chart.js, `canvas`, atau
  gambar eksternal.
- CSS hanya di `<style>` dan hanya properti sederhana (`margin`, `padding`, `border`,
  `background-color`, `font-size`, `font-weight`, `text-align`, `width`, `page-break-inside`).
  Tanpa flexbox, grid, `calc()`, `box-shadow`, `border-radius`, atau font Google.
- Layout dua kolom memakai `<table>`, bukan `display: flex`.
- Bagian berurutan: ringkasan, pesanan per status, pembayaran per jenis, rincian harian, stok dan
  pemakaian sparepart, kinerja mekanik, catatan metodologi.
- Setiap tabel memakai `@forelse` + baris empty state.

### 6.9 Halaman web dan tombol PDF

- `index.blade.php` menyisipkan partial baru `stok-laporan.blade.php` dan
  `kinerja-laporan.blade.php` setelah `tabel-laporan`.
- Tombol "Unduh PDF" di `filter-laporan.blade.php` atau header, berisi query `mulai`/`selesai`
  yang sedang aktif.
- Bila rentang lebih dari 5 bulan, tombol tampil nonaktif dengan keterangan satu baris.

## 7. Tugas web (Alif)

- [x] `composer require barryvdh/laravel-dompdf:^3.1.2`, commit `composer.lock` (v3.1.2, commit `1748535`).
- [x] Tambah `stokSparepart()`, `kinerjaMekanik()`, `statusStok()`, dan
      `RENTANG_PDF_MAKS_BULAN` di `ReportService`.
- [x] Refactor `LaporanController` ke `rentangLaporan()` dan `dataLaporan()`, tambah `pdf()`.
- [x] Buat `EnsureUserIsPemilik`, daftarkan alias `pemilik`, pindahkan route laporan.
- [x] Sembunyikan menu Laporan untuk admin.
- [x] Buat `laporan/pdf.blade.php`, partial `stok-laporan`, `kinerja-laporan`, dan tombol PDF.
- [x] Preset rentang di halaman laporan tetap jalan; preset yang melebihi 5 bulan menonaktifkan
      tombol PDF.
- [x] Jalankan `vendor/bin/pint --dirty --format agent`.
- [x] Perbarui `.docs/EXCEPTION_FLOW_DAN_UI.md` dan `.docs/TUGAS_LANJUTAN.md`.
- [x] `.docs/PRD_FITUR_TERTUNDA.md`: butir "ekspor backend belum ada" sudah diperbarui.

### 7.1 Test wajib

Feature test baru `tests/Feature/Admin/LaporanPdfTest.php`:

- Pemilik mengunduh PDF: `application/pdf`, `attachment`, nama file
  `laporan-bengkel-YYYYMMDD-YYYYMMDD.pdf`, isi diawali `%PDF-`.
- Rentang kosong tetap terbit.
- Rentang tidak valid redirect ke halaman laporan + session error, tanpa file.
- Rentang 6 bulan ditolak dengan pesan batas 5 bulan.
- Admin mendapat 403 pada halaman dan PDF.
- Tamu diarahkan ke login.
- `?mulai=abc` tidak 500.
- View PDF memuat semua judul bagian.

Feature test baru `tests/Feature/Admin/LaporanPerluasanTest.php`:

- Pemakaian hanya dari detail `disetujui`.
- Status stok habis, menipis, dan aman.
- Pemakaian di luar rentang diabaikan.
- Satu pesanan tim dihitung untuk setiap mekanik; `total_pesanan_unik` tetap satu.
- Mekanik soft-deleted tetap muncul dengan `dihapus => true`.
- Durasi memakai `waktu_selesai`, fallback `dilepas_at`, dan `sedang_berjalan` bila keduanya null.
- Pengerjaan tanpa `waktu_mulai` diabaikan.

Ubah `tests/Feature/Admin/TampilanPerRoleTest.php`: admin tidak melihat tautan laporan, pemilik
melihatnya.

## 8. Tugas mobile (Ucil)

Tidak ada perubahan. Laporan tetap di web saja; API mobile tidak ditambah endpoint laporan.

## 9. Exception flow

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Admin membuka `/admin/laporan` | 403 "Hanya pemilik bengkel yang boleh membuka laporan." | rencana |
| Admin membuka `/admin/laporan/pdf` | 403, tidak ada file | rencana |
| Admin melihat sidebar | Menu Laporan tidak tampil | rencana |
| Pelanggan membuka panel | Ditahan middleware `admin` (403) | sudah ada |
| Tamu membuka halaman atau PDF | Redirect ke login | sudah ada |
| Tanggal format salah (`?mulai=abc`) | Pesan format di halaman; PDF redirect + pesan; bukan 500 | rencana |
| Tanggal mulai setelah selesai | Pesan galat, halaman dan PDF sama | sudah ada (halaman) |
| Tanggal di masa depan | Pesan galat, halaman dan PDF sama | sudah ada (halaman) |
| Rentang lebih dari 366 hari | Pesan galat; PDF tidak terbit | sudah ada (halaman) |
| Rentang PDF lebih dari 5 bulan | Tombol nonaktif + keterangan; URL langsung redirect + pesan | rencana |
| Rentang kosong tanpa transaksi | PDF tetap terbit, tiap bagian menampilkan "Belum ada data" | rencana |
| Sparepart `menunggu` atau `ditolak` | Tidak dihitung pemakaian | rencana |
| Stok 0 atau di bawah minimal | Label habis / menipis di daftar stok kritis | rencana |
| Mekanik soft-deleted | Tetap muncul dengan label "(dihapus)" | rencana |
| Pengerjaan tanpa `waktu_mulai` | Tidak dihitung di kinerja | rencana |
| Penugasan belum selesai | Dihitung `sedang_berjalan`, durasi tidak menambah menit | rencana |
| Folder `storage/fonts` tidak writable | Render PDF gagal 500; dicegah lewat langkah deploy | rencana |
| Klik Unduh PDF dua kali | Dua file unduh terpisah; tidak ada data berubah | ditunda: tidak berbahaya |

## 10. Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Filter rentang tanggal | 1 rentang per laporan | Dua input tanggal + preset | Jumlah kecil, date picker lebih cepat dari combobox |
| Daftar pesanan | Ribuan sepanjang hidup bengkel | Agregat per status, bukan daftar | PDF tidak memuat ribuan baris |
| Rincian harian | Maksimal 366 hari di web, 5 bulan di PDF | Hanya hari beraktivitas; empty state | Tahun kosong tidak jadi 366 baris nol |
| Pemakaian sparepart | Ratusan item | Maksimal 10 teratas | PDF ringkas; rincian lengkap ada di master sparepart |
| Stok kritis | Puluhan item | Maksimal 20 teratas, label warna | Yang perlu ditindak langsung terlihat |
| Kinerja mekanik | 1 sampai 3 mekanik per mobil, puluhan mekanik total | Tabel semua mekanik beraktivitas | Jumlahnya tetap kecil, tidak perlu pagination |

## 11. Bukti visual

| Jalur | Dilihat di | Hasil |
|---|---|---|
| Pemilik buka `/admin/laporan`, pilih rentang, lihat semua bagian | Browser | [not verified] |
| Pemilik klik Unduh PDF, buka file | PDF viewer | [not verified] |
| PDF dua halaman atau lebih: kop, header tabel berulang, nomor halaman | PDF viewer | [not verified] |
| Admin login: sidebar tanpa menu Laporan | Browser | [not verified] |
| Admin buka `/admin/laporan` dan `/admin/laporan/pdf` | Browser | [not verified] |
| `?mulai=abc` di halaman dan di PDF | Browser | [not verified] |
| Rentang 6 bulan: tombol PDF nonaktif + keterangan | Browser | [not verified] |
| Rentang kosong: PDF tetap terbit dengan pesan kosong | PDF viewer | [not verified] |

## 12. Risiko teknis dan mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Rentang sampai 5 bulan | Query banyak dan PDF tebal | PDF tanpa grafik; daftar dibatasi 10 dan 20 baris; Query agregat |
| Waktu render dompdf | Request lambat di server kecil | Hanya teks dan border, tanpa gambar atau font eksternal |
| Memori dompdf | Proses 500 bila gambar besar | Tanpa logo dan gambar remote; `enable_remote` tetap false |
| dompdf tidak mendukung flexbox/grid | Layout rusak | Semua posisi memakai `<table>` dan CSS sederhana |
| Karakter UTF-8 | Nama atau satuan tampil kotak | `<meta charset="utf-8">` dan `DejaVu Sans` |
| `storage/fonts` belum writable | Render pertama gagal | Pastikan folder ada dan bisa ditulis saat deploy |
| Tabel terpotong antar halaman | Baris hilang atau header tidak berulang | `thead` sebagai `table-header-group`, `tr` dengan `page-break-inside: avoid` |
| Zona waktu | Tanggal laporan bergeser | Tetap memakai `start_utc` dan `end_utc` dari `rentang()` |
| Angka per mekanik lebih besar dari total unik | Terbaca sebagai salah hitung | Aturan ditulis di PRD dan catatan kaki PDF |
| Versi package tidak cocok | Composer gagal atau aplikasi error | Pin `^3.1.2`, commit `composer.lock`, jalankan `composer install` di server |

## 13. Selesai bila

- Pemilik mengunduh `laporan-bengkel-YYYYMMDD-YYYYMMDD.pdf` yang terbuka di PDF viewer.
- PDF memuat ringkasan, pesanan per status, pembayaran per jenis, rincian harian, stok dan
  pemakaian sparepart, serta kinerja mekanik.
- Kop tampil di setiap halaman, header tabel berulang, dan nomor halaman benar.
- Admin tidak melihat menu Laporan dan mendapat 403 pada halaman maupun PDF.
- Rentang tidak valid menampilkan pesan yang sama di halaman dan PDF, tanpa file terunduh.
- Rentang lebih dari 5 bulan ditolak dengan keterangan yang jelas.
- Rentang kosong tetap menghasilkan PDF.
- `php artisan test` lulus untuk test laporan lama dan baru.
- Tabel exception flow, skala UI, dan bukti visual di atas terisi, bukan `[not verified]`.
