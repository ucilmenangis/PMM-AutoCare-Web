# Business Analyst: Daftar Temuan

Keterangan status: ✅ = sudah dikerjakan, ⬜ = belum dikerjakan

> **Catatan verifikasi:** setiap ✅ di bawah ini sudah dicek langsung ke kode pada
> 2026-09-29, bukan berdasarkan asumsi. Bila ada yang tidak sesuai, koreksi barisnya.

| Status | No | Kategori | Temuan | Contoh pertanyaan dosen | Lokasi | Prioritas |
|:------:|---:|----------|--------|-------------------------|--------|-----------|
| ✅ | 1 | Logika salah | Pendapatan laporan ikut menghitung pesanan ditolak, dibatalkan, dan menunggu | "Kok pesanan ditolak masuk pendapatan?" | `ReportController.php:43,61` | Tinggi |
| ✅ | 2 | Logika salah | Rasio non-tunai selalu 0 karena `tb_pembayaran` tidak pernah diisi | "Rasio ini datanya dari mana?" | `ReportController.php:144` | Tinggi |
| ⬜ | 3 | Logika salah | Jam slot yang sudah ada booking bisa diubah tanpa notifikasi | "Pelanggan tahu nggak jadwalnya pindah?" | `UpdateSlotRequest`, `SlotController@update` | Tinggi |
| ✅ | 4 | Logika salah | Slot/jadwal yang sudah kedaluwarsa, dan janji yang sudah lewat masih bisa diterima | "... kok masih bisa diterima?" | `PesananController@terima` | Tinggi |
| ✅ | 5 | Kapasitas | Satu mobil bisa di-booking berkali-kali sekaligus | "Satu mobil servis di 3 jadwal?" | `BookingService:348` | Tinggi |
| ✅ | 6 | Kapasitas | Kuota slot sampai 20, padahal mekanik aktif cuma 4 | "Siapa yang ngerjain 20 mobil?" | `StoreSlotRequest`, `UpdateSlotRequest` | Tinggi |
| ⬜ | 7 | Kapasitas | Satu mekanik bisa pegang banyak mobil sekaligus | "Mekaniknya punya 5 tangan?" | `TerimaPesananRequest` | Sedang |
| ✅ | 8 | Kapasitas | Jumlah layanan sampai 20 per jenis | "Ganti oli 20 kali untuk 1 mobil?" | `StorePesananRequest:29` | Tinggi |
| ✅ | 9 | Kapasitas | Jam slot bebas (02:00, seharian penuh) dan boleh tumpang tindih | "Bengkel buka jam 2 pagi?" | `StoreSlotRequest`, `UpdateSlotRequest` | Tinggi |
| ⬜ | 10 | Kapasitas | Pemakaian sparepart sampai 999 per pesanan | "999 busi untuk 1 mobil?" | `CatatSparepartRequest:18` | Sedang |
| ⬜ | 11 | Kapasitas | Target deadline tanpa batas atas, tahun 2099 diterima | "Deadline 70 tahun lagi?" | `TerimaPesananRequest`, `RescheduleDeadlineRequest` | Rendah |
| ⬜ | 12 | Alur tidak tuntas | Pembayaran tidak ada; pesanan bisa selesai tanpa bayar; nota bisa dibuka di pesanan ditolak | "Bayarnya gimana?" | `NotaController`, route | Siapkan jawaban |
| ⬜ | 13 | Alur tidak tuntas | Layanan dan harga tidak bisa dikelola dari web | "Kalau harga naik, ubahnya di mana?" | `routes/web.php` | Siapkan jawaban |
| ⬜ | 14 | Alur tidak tuntas | Tidak ada alih tugas mekanik, padahal pesan error menyuruh "alihkan" | "Mekanik sakit, mobilnya gimana?" | `MekanikController@destroy` | Siapkan jawaban |
| ⬜ | 15 | Alur tidak tuntas | Mekanik yang masih bertugas bisa dinonaktifkan | "Mekanik nonaktif tapi masih kerja?" | `MekanikController@toggle` | Tinggi |
| ⬜ | 16 | Alur tidak tuntas | Tabel keluhan tambahan ada, tapi fiturnya tidak ada | "Tabel ini dipakai di mana?" | `tb_keluhan_tambahan` | Rendah |
| ✅ | 17 | Alur tidak tuntas | Admin tidak bisa melihat daftar pelanggan dan mobil di web | "Admin cari data pelanggan di mana?" | `routes/web.php` | Sedang |
| ⬜ | 18 | Validitas data | No HP pelanggan tidak divalidasi ("abc" diterima), tidak konsisten dengan no HP mekanik | "No HP isinya huruf?" | `RegisterRequest`, `UpdateProfilRequest` | Sedang |
| ⬜ | 19 | Validitas data | Format plat bebas; edit plat ikut mengubah nota lama | "Nota lama kok platnya berubah?" | `StoreMobilRequest`, `UpdateMobilRequest` | Sedang |
| ⬜ | 20 | Kualitas | CRUD mekanik dan sparepart web tidak punya test | "Buktinya fitur ini jalan?" | `tests/Feature/Admin/` | Rendah |

## Ringkasan Progres

- Total temuan: 20
- Sudah dikerjakan: **7**
- Belum dikerjakan: **13**

### Sudah dikerjakan

| No | Dikerjakan oleh | Keterangan |
|---:|-----------------|------------|
| 1 | Teman | Pendapatan hanya dihitung dari pesanan `selesai` |
| 4 | Teman | Slot kedaluwarsa & janji lewat tidak bisa lagi diterima |
| 5 | Teman | Satu mobil diblokir dari booking ganda (`BookingService:348`) |
| 8 | Teman | Jumlah layanan dibatasi `max:1` per jenis per mobil |
| 2 | Saya | `PembayaranSeeder` + pesanan selesai kedua → rasio non-tunai 50% |
| 6 | Saya | Kuota diikat ke jumlah mekanik aktif (dinamis, bukan 20 tetap) |
| 9 | Saya | Jam operasional 07:00–21:00 + deteksi tumpang tindih rentang |

### Belum dikerjakan — bagian saya

| No | Prioritas | Catatan |
|---:|-----------|---------|
| 3 | Tinggi | **Teman klaim sudah, tapi belum terverifikasi di kode** — `SlotController@update` belum mengirim notifikasi apa pun ke pelanggan saat jam slot berubah |
| 15 | Tinggi | **Teman klaim sudah, tapi belum terverifikasi** — `MekanikController@toggle` masih `update(['aktif' => ...])` tanpa cek `jumlahTugasBerjalan()` |
| 7 | Sedang | `TerimaPesananRequest` belum cek apakah mekanik sudah pegang tugas lain |
| 10 | Sedang | `CatatSparepartRequest` masih `max:999` |
| 17 | Sedang | Selesai 4 Nov 2026: menu Pelanggan (`PelangganController`) untuk lihat, cari, ubah, dan hapus akun pelanggan; mobil ditampilkan |
| 18 | Sedang | `no_hp` pelanggan masih `nullable\|string\|max:20` (tanpa `digits_between`) |
| 19 | Sedang | Plat bebas + edit plat mengubah nota lama |
| 11 | Rendah | Deadline belum punya batas atas |
| 16 | Rendah | `tb_keluhan_tambahan` belum ada CRUD-nya |
| 20 | Rendah | Belum ada test CRUD sparepart (happy path) |
| 12, 13, 14 | Siapkan jawaban | Perlu disiapkan penjelasan untuk dosen |

> **Catatan temuan #4:** teks awal pada screenshot terpotong. Isi yang terlihat:
> "... kedaluwarsa, dan janji yang sudah lewat masih bisa diterima". Rekonstruksi
> lengkapnya kemungkinan: *"Slot/jadwal yang sudah kedaluwarsa, dan janji yang sudah
> lewat masih bisa diterima"* — mohon dikoreksi bila berbeda.

> **Catatan #3 dan #15:** temanmu menyatakan keduanya sudah dikerjakan, tetapi hasil
> pembacaan kode per 2026-09-29 belum menunjukkan perubahannya. Kemungkinan belum
> ter-push, atau ada di branch lain. Mohon dicek ulang sebelum dicentang.

*Terakhir diperbarui: 2026-09-29*
