# PRD Revisi Tampilan PDF Laporan Bengkel

Ditulis 27 November 2026. Web: Alif. Mobile: tidak berubah. Menunggu ACC ucil sebelum dikerjakan.
Dokumen ini merevisi **tampilan** PDF laporan di `.docs/PRD_EKSPOR_PDF_LAPORAN.md`: dari A4
landscape yang melebar menjadi A4 portrait minimalis yang muat dibaca.

Catatan penting: fitur PDF belum dibangun. Belum ada `barryvdh/laravel-dompdf`, route
`admin.laporan.pdf`, `LaporanController::pdf()`, maupun `resources/views/laporan/pdf.blade.php`.
Jadi dokumen ini menetapkan tampilan **sebelum** kode ditulis, bukan menambal CSS yang sudah ada.

## 1. Masalah

PDF laporan dengan kertas melebar dan banyak kolom membuat tabel menumpuk ke samping. Akibatnya:

- teks harus dikecilkan supaya muat, sehingga sulit dibaca;
- mata harus bergerak jauh dari kolom pertama ke kolom terakhir;
- hasil cetak di kertas A4 biasa menyisakan tepi kosong besar atau justru terpotong.

Tujuan revisi: satu halaman A4 tegak yang bisa dibaca tanpa zoom, setiap angka tetap terlihat,
dan hasil cetak rapi.

## 2. Keputusan tampilan

| Aspek | Lama (PRD ekspor PDF) | Baru | Alasan |
|---|---|---|---|
| Kertas | A4 landscape | **A4 portrait** | Tegak lebih lazim untuk laporan dan tidak melebar |
| Gaya | Belum ditentukan | **Minimalis rapi**, aksen biru `#1F3864` | Bersih, mudah dibaca, hemat tinta |
| Jumlah kolom rincian harian | 6 | **5** | Persen non-tunai digabung ke sel pendapatan |
| Kinerja mekanik | 7 kolom | **6** | Kolom "sebagai PJ" jadi keterangan di sel nama |
| Stok | 1 tabel 6 kolom | **2 tabel 4–3 kolom** | Dua tabel sempit lebih terbaca daripada satu tabel lebar |
| Isi | Semua bagian | **Tetap semua bagian** | Tidak ada data yang dihapus |
| Kop | Empat baris | **Dua baris** | Menghemat tinggi halaman |

## 3. Ukuran dan tipografi

- Kertas A4 portrait: 210 × 297 mm.
- Margin: kiri dan kanan 14 mm (lebar isi 182 mm), atas 22 mm (ruang kop), bawah 16 mm
  (ruang kaki).
- Font `DejaVu Sans`, sama seperti PRD lama.
- Ukuran huruf: nama bengkel di kop 13 pt, judul laporan 11 pt, judul bagian 10 pt, isi tabel
  8 pt, teks bantuan di bawah angka 7 pt, kaki halaman 7 pt.
- Tinggi baris minimal 5 mm; `line-height` 1,35.
- Tidak ada huruf yang lebih kecil dari 7 pt. Kalau tidak muat, kurangi kolom, bukan huruf.

## 4. Gaya visual minimalis

- Latar putih di seluruh halaman. Tidak ada blok warna penuh.
- Garis tabel 0,4 pt warna `#CBD5E1`. Garis bawah baris judul header 1 pt warna `#1F3864`.
- Header tabel: latar `#EFF3F9` tipis, teks `#1F3864` tebal, bukan latar biru tua.
- Baris genap latar `#FAFBFD` sangat tipis (zebra). Baris ganjil putih.
- Angka uang dan jumlah rata kanan. Teks (nama, status) rata kiri. Kolom sempit (tanggal,
  jumlah kecil) rata tengah bila lebih mudah dibaca.
- Judul bagian: teks `#1F3864` tebal, bergaris bawah 0,5 pt `#CBD5E1`, jarak bawah 2 mm.
- Jarak antar bagian 6 mm.
- Tanpa `box-shadow`, gradien, sudut membulat, atau gambar latar.
- Angka uang memakai format `Rp 1.250.000` tanpa desimal.

## 5. Susunan isi dan kolom per bagian

Semua lebar kolom ditulis persen dan berjumlah 100%. Total lebar = 182 mm.

| Bagian | Kolom dan lebar | Catatan |
|---|---|---|
| Ringkasan | Satu tabel 2 kolom × 2 baris, tiap sel 50% | Sel berisi label kecil (7 pt) dan angka besar (12 pt). Isi: pesanan masuk, pendapatan, mulai dikerjakan, rasio non-tunai |
| Pesanan per status | Status 70%, Jumlah 30% | Label status memakai sebutan pendek: "Menunggu", "Diterima", "Ditolak", "Dikerjakan", "Siap dicek", "Selesai", "Dibatalkan" |
| Pembayaran per jenis | Jenis 40%, Transaksi 25%, Nominal 35% | Tiga baris: Tunai, Transfer, Garansi, lalu baris total |
| Rincian harian | Tanggal 18%, Masuk 13%, Dikerjakan 15%, Lunas 13%, Pendapatan 41% | Di bawah nominal pendapatan, teks 7 pt: "non-tunai 42%". Bila transaksi 0, tulis tanda "-" |
| Stok dan pemakaian | Tabel pemakaian: Nama 40%, Terpakai 15%, Nilai 25%, Stok 20% · Tabel stok kritis: Nama 50%, Stok/Min 25%, Status 25% | Ringkasan stok (total item, habis, menipis) jadi satu baris teks di atas tabel, bukan tabel tambahan |
| Kinerja mekanik | Mekanik 30%, Pesanan 12%, Selesai 12%, Total jam 18%, Rata-rata 14%, Berjalan 14% | Nama mekanik memuat keterangan kecil "(PJ 6)" dan label "(nonaktif)" atau "(dihapus)" bila perlu |
| Catatan metodologi | Satu paragraf, lebar penuh | Dua kalimat pendek: sumber pendapatan, dan aturan satu mobil dihitung untuk setiap mekanik |

Aturan tambahan:

- Nama panjang (sparepart, mekanik) memakai `word-wrap: break-word` dan tidak boleh menabrak
  kolom sebelah.
- Setiap tabel memakai `@forelse` dengan satu baris empty state: "Belum ada data pada periode ini."
- Bagian yang kosong tetap menampilkan judul dan baris kosong, tidak disembunyikan, supaya susunan
  halaman tetap sama antara periode berisi dan kosong.

## 6. Kop, kaki, dan nomor halaman

- Kop dua baris di setiap halaman:
  - Baris 1: "PMM AUTOCARE" (13 pt, tebal, biru) di kiri, "Laporan Bengkel" (11 pt) di kanan.
  - Baris 2: "Periode 1 Sep 2026 sampai 30 Sep 2026 · Dibuat 27 Nov 2026 14.10 · oleh Alif"
    (7 pt, abu-abu).
- Kop diberi garis bawah 1 pt `#1F3864` dengan jarak 2 mm.
- Kaki satu baris, 7 pt abu-abu: "Pendapatan dihitung dari pembayaran lunas menurut tanggal
  bayar." Nomor halaman "Halaman X dari Y" di kanan bawah.
- Nomor halaman ditulis lewat `page_text()` setelah `render()`, di posisi
  `lebar_halaman - 90 pt` dan `tinggi_halaman - 20 pt`, seperti rencana PRD lama. CSS
  `counter(page)` tidak dipakai karena dompdf tidak mendukungnya.
- Kop dan kaki memakai `position: fixed` di dalam area margin, sehingga tidak memakan tinggi isi.

## 7. Aturan cetak

- `thead { display: table-header-group; }` supaya judul kolom berulang di halaman berikutnya.
- `tr { page-break-inside: avoid; }` supaya satu baris tidak terbelah dua halaman.
- Blok kecil (ringkasan, tabel status, tabel pembayaran) memakai `page-break-inside: avoid` agar
  tidak terpotong di tengah.
- Tabel panjang (rincian harian) boleh terpotong antar baris, bukan di tengah baris.
- Tidak ada halaman kosong di akhir dokumen: jangan menaruh `page-break-after` di elemen terakhir.

## 8. Yang tidak berubah

- Sumber data dan aturan hitung tetap: pendapatan dari pembayaran lunas menurut tanggal bayar,
  status pesanan dari tanggal pesan, hanya detail `disetujui`, satu mobil dihitung satu untuk
  produktivitas.
- Nama file tetap `laporan-bengkel-YYYYMMDD-YYYYMMDD.pdf`.
- Akses tetap pemilik saja; batas rentang PDF tetap 5 bulan; perilaku galat tetap redirect ke
  halaman laporan dengan pesan yang sama.
- Grafik tetap tidak dicetak di PDF.
- Halaman web laporan tidak berubah tampilannya.

## 9. Exception flow

| Skenario | Perilaku sistem | Status |
|---|---|---|
| PDF satu halaman untuk periode pendek | Semua bagian muat, tidak ada baris terpotong | rencana |
| PDF lebih dari satu halaman | Kop dan kaki berulang, header tabel berulang, nomor halaman naik | rencana |
| Rincian harian sampai ~153 hari (batas 5 bulan) | Tabel mengalir ke halaman berikutnya per baris, tidak melebihi lebar | rencana |
| Periode tanpa transaksi | Semua bagian tampil dengan baris "Belum ada data", PDF tetap terbit | rencana |
| Nama sparepart atau mekanik sangat panjang | Dibungkus ke baris baru di dalam sel, tidak menabrak kolom lain | rencana |
| Teks beraksen dan karakter khusus | Tampil normal dengan `DejaVu Sans`, tidak jadi kotak | rencana |
| Dicetak hitam-putih | Tetap terbaca: garis dan tebal huruf membedakan bagian, bukan hanya warna | rencana |
| Baris terakhir tepat di batas halaman | Pindah utuh ke halaman berikutnya, tidak terbelah | rencana |
| Halaman terakhir nyaris kosong | Tidak dibuat halaman tambahan hanya untuk kaki | rencana |
| Jumlah mekanik banyak (mis. 30) | Tabel kinerja mengalir ke halaman berikutnya dengan header berulang | rencana |

## 10. Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Ringkasan angka | 4 angka tetap | Grid 2×2 dalam satu tabel | Jumlah tetap, mudah dibandingkan |
| Pesanan per status | 7 status tetap | Daftar dua kolom | Selalu tujuh baris, tidak perlu pagination |
| Pembayaran per jenis | 3 jenis + total | Daftar tiga kolom | Jumlah tetap |
| Rincian harian | Maksimal ~153 hari di PDF | Tabel 5 kolom, header berulang | Batas 5 bulan menjaga PDF tetap wajar |
| Pemakaian sparepart | Ratusan item | Maksimal 10 teratas | PDF ringkas; rincian lengkap ada di master sparepart |
| Stok kritis | Puluhan item | Maksimal 20 teratas | Yang perlu ditindak langsung terlihat |
| Kinerja mekanik | Puluhan mekanik | Tabel 6 kolom | Jumlahnya kecil, tidak perlu pagination |

## 11. Bukti visual

| Jalur | Dilihat di | Hasil |
|---|---|---|
| PDF satu halaman (periode pendek) | PDF viewer | [not verified] |
| PDF dua halaman atau lebih: kop, header tabel berulang, nomor halaman | PDF viewer | [not verified] |
| Tabel rincian harian terpanjang dalam batas 5 bulan | PDF viewer | [not verified] |
| Periode kosong: semua bagian tampil dengan baris kosong | PDF viewer | [not verified] |
| Nama sparepart sangat panjang | PDF viewer | [not verified] |
| Hasil cetak A4 di printer atau pratinjau cetak | Pratinjau cetak | [not verified] |
| Hasil cetak hitam-putih | Pratinjau cetak grayscale | [not verified] |

## 12. Rencana kerja

- [x] Pastikan `barryvdh/laravel-dompdf` terpasang bila belum (mengikuti PRD ekspor PDF).
- [x] Buat `resources/views/laporan/pdf.blade.php` sesuai §3–§7: CSS tetap, lebar kolom persen,
      kop dua baris, kaki satu baris, `@forelse` per tabel.
- [x] Set `setPaper('a4', 'portrait')` dan font `DejaVu Sans` di `LaporanController::pdf()`.
- [x] Pastikan margin dompdf (atas 22 mm, bawah 16 mm, kiri/kanan 14 mm) dipasang lewat
      `@page`, bukan opsi global yang menimpa kop.
- [ ] Uji dengan data nyata: periode satu hari, satu bulan, dan lima bulan penuh (belum dijalankan).
- [ ] Cetak satu PDF ke pratinjau dan periksa tidak ada teks melewati margin (belum dijalankan).
- [ ] Isi tabel §11, ganti `[not verified]` dengan hasil sebenarnya (belum).

## 13. Selesai bila

- Tidak ada teks atau kolom yang melewati margin 14 mm di kedua sisi.
- Tidak ada huruf di bawah 7 pt.
- Semua bagian tetap tercetak dan terbaca tanpa zoom di A4 portrait.
- Kop, kaki, dan nomor halaman tampil benar di setiap halaman, termasuk halaman kedua dan
  seterusnya.
- Periode kosong tetap menghasilkan PDF yang rapi, tanpa halaman kosong tambahan.
- Hasil cetak hitam-putih tetap membedakan judul bagian, header tabel, dan baris.
- Tabel §11 terisi semua, bukan `[not verified]`.
