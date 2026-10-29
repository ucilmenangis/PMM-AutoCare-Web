# Audit Alur Bisnis PMM AutoCare

Tanggal: 29 September 2026
Tujuan: persiapan uji dosen. Dosen menguji aturan bisnis, bukan hanya format input. Pertanyaannya selalu berpola "memangnya bisa terjadi di bengkel sungguhan?", misalnya slot di tanggal lampau atau 100 mobil dalam satu slot.

Cakupan audit: backend Laravel (route, controller, service, form request). Aplikasi Flutter dan tampilan web selain halaman pesanan belum diperiksa.

## Status perbaikan

| No | Temuan | Status | Commit |
|---|---|---|---|
| 1 | Pendapatan laporan owner ikut menghitung pesanan ditolak, dibatalkan, dan menunggu | Sudah diperbaiki: hanya pesanan selesai | `a0a65e1` |
| 5 | Satu mobil bisa dibooking berkali kali sekaligus | Sudah diperbaiki: mobil dengan pesanan aktif ditolak (mobile dan web) | `38cf08e` |
| 8 | Jumlah layanan bisa 20 per jenis (ganti oli 20 kali untuk 1 mobil) | Sudah diperbaiki: tiap layanan maksimal 1 per pesanan | `f26a881` |
| 15 | Mekanik yang masih bertugas bisa dinonaktifkan | Sudah diperbaiki, tetapi belum ada test khusus | `d1c7b94` |
| 2 | Kuota slot lama tidak ikut turun saat mekanik dinonaktifkan | Sudah diperbaiki: kuota efektif saat booking maksimal jumlah mekanik aktif | `bcc56fc` |
| 3 | Jam slot yang sudah ada booking bisa diubah tanpa notifikasi ke pelanggan | Sudah diperbaiki: jam slot dengan pesanan aktif dikunci | `68ea3b2` |
| 4 | Pesanan menunggu tidak pernah kedaluwarsa; janji yang sudah lewat masih bisa diterima | Sudah diperbaiki: ditolak otomatis tiap 15 menit, tombol Terima menolak slot lewat | `e2fc932` |
| 6 | Kuota slot sampai 20 padahal mekanik aktif 4 | Sudah diperbaiki (Alif): kuota maksimal sama dengan jumlah mekanik aktif | `cf6ebdd` |
| 9 | Jam slot bebas dan boleh tumpang tindih | Sudah diperbaiki: jam 08:30 sampai 17:30 sesuai Instagram PMM, tumpang tindih ditolak | `c7cbea6`, `cf6ebdd` |
| Baru | Admin harus membuat slot manual setiap hari | Sudah dibuat: jadwal otomatis 7 hari ke depan dari template (efisiensi, SDG 8 target 8.2) | `357680b` |

Seluruh test lulus: 136 test. Sisa pekerjaan ada di `.docs/TUGAS_LANJUTAN.md`.

## Temuan lengkap

| No | Kategori | Temuan | Contoh pertanyaan dosen | Lokasi |
|---|---|---|---|---|
| 1 | Logika salah | Pendapatan ikut menghitung pesanan yang tidak jadi | "Kok pesanan ditolak masuk pendapatan?" | `ReportController` |
| 2 | Logika salah | Rasio non tunai selalu 0 karena tabel pembayaran tidak pernah diisi | "Datanya dari mana?" | `ReportController@nonCashRatio` |
| 3 | Logika salah | Jam slot yang sudah dibooking bisa diubah diam diam | "Pelanggan tahu jadwalnya pindah?" | `UpdateSlotRequest` |
| 4 | Logika salah | Pesanan lama tidak kedaluwarsa dan masih bisa diterima | "Booking kemarin kok masih bisa diterima?" | `PesananController@terima` |
| 5 | Kapasitas | Satu mobil dibooking berkali kali | "Satu mobil servis di 3 jadwal?" | `BookingService` |
| 6 | Kapasitas | Kuota slot sampai 20, mekanik aktif hanya 4 | "Siapa yang mengerjakan 20 mobil?" | `StoreSlotRequest` |
| 7 | Kapasitas | Satu mekanik bisa pegang banyak mobil sekaligus | "Mekaniknya punya 5 tangan?" | `TerimaPesananRequest` |
| 8 | Kapasitas | Jumlah layanan sampai 20 per jenis | "Ganti oli 20 kali?" | `StorePesananRequest` |
| 9 | Kapasitas | Jam slot bebas (jam 2 pagi, seharian) dan boleh tumpang tindih | "Bengkel buka jam 2 pagi?" | `StoreSlotRequest` |
| 10 | Kapasitas | Pemakaian sparepart sampai 999 per pesanan | "999 busi untuk 1 mobil?" | `CatatSparepartRequest` |
| 11 | Kapasitas | Target deadline tanpa batas atas (tahun 2099 diterima) | "Deadline 70 tahun lagi?" | `TerimaPesananRequest` |
| 12 | Alur belum tuntas | Modul pembayaran belum ada; nota bisa dibuka untuk pesanan ditolak | "Bayarnya bagaimana?" | `NotaController` |
| 13 | Alur belum tuntas | Layanan dan harga tidak bisa dikelola dari web | "Kalau harga naik, ubahnya di mana?" | `routes/web.php` |
| 14 | Alur belum tuntas | Tidak ada alih tugas mekanik | "Mekanik sakit, mobilnya bagaimana?" | `MekanikController` |
| 15 | Alur belum tuntas | Mekanik bertugas bisa dinonaktifkan | "Nonaktif tapi masih kerja?" | `MekanikController@toggle` |
| 16 | Alur belum tuntas | Tabel keluhan tambahan ada, fiturnya tidak ada | "Tabel ini dipakai di mana?" | `tb_keluhan_tambahan` |
| 17 | Alur belum tuntas | Admin tidak bisa melihat daftar pelanggan dan mobil | "Cari data pelanggan di mana?" | `routes/web.php` |
| 18 | Validitas data | No HP pelanggan bisa diisi huruf; no HP mekanik wajib 10 sampai 13 digit | "No HP isinya huruf?" | `RegisterRequest` |
| 19 | Validitas data | Format plat bebas; edit plat ikut mengubah nota lama | "Nota lama kok platnya berubah?" | `UpdateMobilRequest` |
| 20 | Kualitas | CRUD mekanik dan sparepart web belum punya test | "Buktinya fitur ini jalan?" | `tests/Feature/Admin` |

## Yang perlu keputusan tim

Nomor 6 dan 9 butuh aturan bisnis bengkel, bukan keputusan teknis:

- Jam buka dan tutup bengkel.
- Apakah kuota satu slot sama dengan jumlah mekanik aktif.

## Jawaban yang disiapkan kalau ditanya

- Nomor 13 dan 14: ditunda sesuai PRD (`.docs/PRD_FITUR_TERTUNDA.md`). Nomor 12 selesai 2026-10-29: admin mencatat pembayaran lunas di panel web dan nota menampilkan statusnya; tombol nota mobile hanya aktif untuk pesanan selesai.
- Hal yang sudah aman: slot tanggal dan jam lampau ditolak (waktu WIB), kuota tidak bisa dikecilkan di bawah yang sudah terisi, booking memakai kunci baris sehingga dua orang tidak bisa merebut kuota terakhir bersamaan, stok sparepart tidak bisa minus, pembatalan hanya saat menunggu dan kuota dikembalikan.

## Catatan data demo

Di database lokal, mobil N 1234 AB (id 1) punya 5 pesanan aktif sisa sebelum perbaikan nomor 5. Mobil itu sekarang tidak bisa dipesan lagi sampai pesanan lamanya selesai, ditolak, atau dibatalkan. Rapikan dulu sebelum demo, atau jalankan `php artisan migrate:fresh --seed` hanya kalau database itu memang boleh dikosongkan.
