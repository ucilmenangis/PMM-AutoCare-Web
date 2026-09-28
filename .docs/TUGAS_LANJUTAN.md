# Tugas Lanjutan: Perbaikan Alur Bisnis

Untuk: tim web PMM AutoCare
Konteks lengkap: `.docs/AUDIT_ALUR_BISNIS.md` (20 temuan dan contoh pertanyaan dosen)

## Sudah selesai, jangan dikerjakan ulang

| No | Perbaikan | Commit |
|---|---|---|
| 1 | Pendapatan laporan hanya dari pesanan selesai | `a0a65e1` |
| 5 | Mobil dengan pesanan aktif tidak bisa dipesan lagi | `38cf08e` |
| 8 | Tiap layanan maksimal 1 per pesanan | `f26a881` |
| 15 | Mekanik yang masih bertugas tidak bisa dinonaktifkan | `d1c7b94` |

Sebelum mulai: `git pull`, lalu `php artisan test --compact`. Harus lulus semua (129 test).

## Aturan kerja

- Setiap perbaikan diberi feature test, satu commit per perbaikan.
- Setelah mengubah file PHP, jalankan `vendor/bin/pint --dirty`.
- Pesan commit singkat berformat `fix: ...`, tanpa baris `Co-Authored-By`.
- Pesan error untuk pengguna ditulis dalam bahasa Indonesia yang jelas, menyebut alasannya.

## Prioritas 1: kerjakan dulu

### No 3. Jam slot yang sudah dibooking bisa diubah diam diam

Masalah: admin mengubah jam slot 08:00 menjadi 13:00, padahal sudah ada pelanggan yang booking. Pelanggan tidak diberi tahu.

Lokasi: `app/Http/Requests/Admin/UpdateSlotRequest.php`, fungsi `after()`.

Cara: kalau slot masih punya pesanan aktif (`Pesanan::STATUS_AKTIF`), tolak perubahan `jam_mulai` dan `jam_selesai`. Kuota dan status buka atau tutup tetap boleh diubah. Ingat kolom jam tersimpan sebagai `08:00:00`, sedangkan form mengirim `08:00`, jadi bandingkan dengan `substr($slot->jam_mulai, 0, 5)`.

Selesai kalau:
- Slot dengan pesanan aktif: ubah jam ditolak 422, ubah kuota tetap berhasil.
- Slot tanpa pesanan aktif: ubah jam tetap berhasil.

Tambah test di `tests/Feature/Admin/SlotScheduleTest.php`.

### No 4. Pesanan lama tidak pernah kedaluwarsa

Masalah: pesanan `menunggu` yang slotnya sudah lewat tetap bisa diterima admin.

Lokasi: `app/Http/Controllers/Admin/PesananController.php`, fungsi `terima()`.

Cara: kalau pesanan punya slot dan waktu selesai slotnya sudah lewat, tolak dengan pesan yang menyarankan admin memakai Tolak. Gunakan `WaktuBisnis::gabung($slot->tanggal, $slot->jam_selesai)` dibanding `WaktuBisnis::sekarang()`. Pesanan walk in (tanpa slot) tidak terkena aturan ini.

Selesai kalau:
- Terima pesanan yang slotnya sudah berakhir ditolak 422, status tetap `menunggu`.
- Terima pesanan yang slotnya belum berakhir tetap berhasil.
- Walk in tetap bisa diterima.

Tambah test di `tests/Feature/Admin/PesananControllerTest.php`. Pakai `Carbon::setTestNow()` supaya waktunya pasti.

Opsional kalau waktu cukup: command terjadwal yang otomatis menolak pesanan `menunggu` yang slotnya sudah berakhir, mengikuti pola `deadline:pantau` di `routes/console.php`.

### Test untuk no 15

Perbaikan sudah ada di `app/Http/Controllers/Admin/MekanikController.php` (fungsi `tolakNonaktifSaatBertugas`), tetapi belum ada test. Buat `tests/Feature/Admin/MekanikTest.php`:
- Mekanik dengan tugas berjalan: toggle dan update `aktif = false` ditolak 422.
- Mekanik tanpa tugas: bisa dinonaktifkan.

## Prioritas 2: butuh keputusan tim dulu

### No 6 dan 9. Kuota dan jam operasional slot

Keputusan yang dibutuhkan:
- Jam buka dan tutup bengkel.
- Apakah kuota satu slot maksimal sama dengan jumlah mekanik aktif.

Lokasi: `StoreSlotRequest.php` dan `UpdateSlotRequest.php`.

Setelah diputuskan:
- Tolak `jam_mulai` sebelum jam buka dan `jam_selesai` setelah jam tutup.
- Tolak slot yang tumpang tindih dengan slot lain di tanggal yang sama. Saat ini yang dicegah hanya jam mulai yang sama persis.
- Batasi `kuota` sesuai keputusan, misalnya `max` sama dengan jumlah mekanik aktif.

Simpan jam buka dan tutup di `config/app.php` supaya tidak ditulis di banyak tempat.

## Prioritas 3: kalau masih ada waktu

| No | Perbaikan | Lokasi | Saran |
|---|---|---|---|
| 7 | Satu mekanik bisa pegang banyak mobil | `TerimaPesananRequest.php` | Tolak mekanik yang `jumlahTugasBerjalan() > 0` |
| 10 | Sparepart sampai 999 per pesanan | `CatatSparepartRequest.php` | Turunkan `max`, misalnya 50 |
| 11 | Deadline tanpa batas atas | `TerimaPesananRequest.php`, `RescheduleDeadlineRequest.php` | Tolak target lebih dari 30 hari ke depan |
| 18 | No HP pelanggan bisa berisi huruf | `Api/V1/RegisterRequest.php`, `Api/V1/UpdateProfilRequest.php` | Samakan dengan mekanik: `digits_between:10,13` |
| 19 | Edit plat mengubah nota lama | `Api/V1/UpdateMobilRequest.php` | Tolak edit plat kalau mobil punya pesanan aktif |
| 20 | CRUD mekanik dan sparepart belum dites | `tests/Feature/Admin/` | Test tambah, ubah, hapus |

Untuk no 18: aplikasi mobile ikut terdampak. Pastikan form registrasi di Flutter juga hanya menerima angka.

## Cukup siapkan jawaban, jangan dikerjakan sekarang

- No 12 (pembayaran), 13 (kelola layanan dan harga dari web), 14 (alih tugas mekanik): terlalu besar. Jawaban ke dosen: ditunda sesuai `.docs/PRD_FITUR_TERTUNDA.md`, tabel pembayaran sudah disiapkan.

## Sebelum demo

Di database lokal, mobil N 1234 AB (id 1) punya 5 pesanan aktif sisa sebelum perbaikan no 5, jadi mobil itu tidak bisa dipesan lagi. Selesaikan, tolak, atau batalkan pesanan lamanya. Jalankan `php artisan migrate:fresh --seed` hanya kalau database itu memang boleh dikosongkan.
