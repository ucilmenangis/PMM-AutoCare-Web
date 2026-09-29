# Tugas Lanjutan: Perbaikan Alur Bisnis

Untuk: tim web PMM AutoCare
Diperbarui: 29 September 2026
Konteks lengkap: `.docs/AUDIT_ALUR_BISNIS.md` (20 temuan dan contoh pertanyaan dosen)

## Sudah selesai, jangan dikerjakan ulang

| No | Perbaikan | Commit |
|---|---|---|
| 1 | Pendapatan laporan hanya dari pesanan selesai | `a0a65e1` |
| 2 | Kuota efektif saat booking tidak melebihi jumlah mekanik aktif, juga untuk slot yang sudah ada | `bcc56fc` |
| 3 | Jam slot yang sudah punya pesanan aktif tidak bisa dipindah (kuota dan status tetap boleh diubah) | `68ea3b2` |
| 4 | Pesanan menunggu yang slotnya berakhir ditolak otomatis (command `pesanan:kedaluwarsa`, tiap 15 menit); tombol Terima menolak slot yang sudah lewat | `e2fc932` |
| 5 | Mobil dengan pesanan aktif tidak bisa dipesan lagi | `38cf08e` |
| 6 | Kuota slot maksimal sama dengan jumlah mekanik aktif (dikerjakan Alif) | `cf6ebdd` |
| 8 | Tiap layanan maksimal 1 per pesanan | `f26a881` |
| 9 | Jam operasional 08:30 sampai 17:30 sesuai Instagram resmi PMM, slot tidak boleh tumpang tindih (aturan tumpang tindih dari Alif) | `c7cbea6`, `cf6ebdd` |
| 15 | Mekanik yang masih bertugas tidak bisa dinonaktifkan | `d1c7b94` |
| Baru | Jadwal otomatis: 4 slot per hari (08:30, 10:30, 13:30, 15:30) untuk 7 hari ke depan, tiap malam 00:05 WIB (command `slot:buat-otomatis`) | `357680b` |

Seluruh test lulus: 136 test.

Pengaturan ada di `config/app.php`: `jam_buka`, `jam_tutup`, `template_slot`, `jadwal_otomatis_hari`.

Penolakan otomatis dan jadwal otomatis hanya berjalan kalau scheduler aktif. Di server: cron menjalankan `php artisan schedule:run` tiap menit. Di laptop: `php artisan schedule:work`.

## Aturan kerja

- `git pull` dulu, lalu `php artisan test --compact`. Harus lulus semua.
- Setiap perbaikan diberi feature test, satu commit per perbaikan.
- Setelah mengubah file PHP, jalankan `vendor/bin/pint --dirty`.
- Pesan commit singkat berformat `fix: ...`, tanpa baris `Co-Authored-By`.
- Pesan error untuk pengguna ditulis dalam bahasa Indonesia yang jelas, menyebut alasannya.
- Jam operasional dan kuota jangan ditulis ulang sebagai angka tetap. Pakai `config('app.jam_buka')`, `config('app.jam_tutup')`, dan `SlotJadwal::jumlahMekanikAktif()`.

## Sisa pekerjaan

### Belum ada test

- No 15: buat `tests/Feature/Admin/MekanikTest.php`. Mekanik dengan tugas berjalan: toggle dan update `aktif = false` ditolak 422. Mekanik tanpa tugas: bisa dinonaktifkan.
- No 6 dan 9 (kode Alif): test untuk slot tumpang tindih dan kuota di atas jumlah mekanik aktif di `tests/Feature/Admin/SlotScheduleTest.php`.

### Perbaikan kecil

| No | Perbaikan | Lokasi | Saran |
|---|---|---|---|
| 7 | Satu mekanik bisa pegang banyak mobil | `TerimaPesananRequest.php` | Tolak mekanik yang `jumlahTugasBerjalan() > 0` |
| 10 | Sparepart sampai 999 per pesanan | `CatatSparepartRequest.php` | Turunkan `max`, misalnya 50 |
| 11 | Deadline tanpa batas atas | `TerimaPesananRequest.php`, `RescheduleDeadlineRequest.php` | Tolak target lebih dari 30 hari ke depan |
| 18 | No HP pelanggan bisa berisi huruf | `Api/V1/RegisterRequest.php`, `Api/V1/UpdateProfilRequest.php` | Samakan dengan mekanik: `digits_between:10,13` |
| 19 | Edit plat mengubah nota lama | `Api/V1/UpdateMobilRequest.php` | Tolak edit plat kalau mobil punya pesanan aktif |
| 20 | CRUD mekanik dan sparepart belum dites | `tests/Feature/Admin/` | Test tambah, ubah, hapus |

Untuk no 18: aplikasi mobile ikut terdampak. Pastikan form registrasi di Flutter juga hanya menerima angka.

### Cukup siapkan jawaban, jangan dikerjakan sekarang

- No 12 (pembayaran), 13 (kelola layanan dan harga dari web), 14 (alih tugas mekanik): terlalu besar. Jawaban ke dosen: ditunda sesuai `.docs/PRD_FITUR_TERTUNDA.md`, tabel pembayaran sudah disiapkan.
- Servis yang lama atau menginap: slot adalah jadwal kedatangan mobil, bukan lama pengerjaan. Lama pengerjaan diatur lewat deadline (`target_selesai_at`) yang bisa lintas hari dan bisa dijadwalkan ulang.

## Sebelum demo

- Mobil N 1234 AB (id 1) di database lokal punya 5 pesanan aktif sisa sebelum perbaikan no 5, jadi mobil itu tidak bisa dipesan lagi. Selesaikan, tolak, atau batalkan pesanan lamanya.
- Slot lama di database lokal masih memakai jam 08:00 dan 10:00. Jalankan `php artisan slot:buat-otomatis` untuk slot baru, atau `php artisan migrate:fresh --seed` hanya kalau database itu memang boleh dikosongkan.
