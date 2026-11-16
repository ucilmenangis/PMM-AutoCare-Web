# Business Analyst: Daftar Temuan

Keterangan status: ✅ = sudah dikerjakan, ⬜ = belum dikerjakan

> **Catatan verifikasi:** semua baris dicek ulang langsung ke kode dan test pada
> 2026-11-09. Bukti tiap baris ada di bagian Ringkasan Progres.

| Status | No | Kategori | Temuan | Contoh pertanyaan dosen | Lokasi | Prioritas |
|:------:|---:|----------|--------|-------------------------|--------|-----------|
| ✅ | 1 | Logika salah | Pendapatan laporan ikut menghitung pesanan ditolak, dibatalkan, dan menunggu | "Kok pesanan ditolak masuk pendapatan?" | `ReportController.php:43,61` | Tinggi |
| ✅ | 2 | Logika salah | Rasio non-tunai selalu 0 karena `tb_pembayaran` tidak pernah diisi | "Rasio ini datanya dari mana?" | `ReportController.php:144` | Tinggi |
| ✅ | 3 | Logika salah | Jam slot yang sudah ada booking bisa diubah tanpa notifikasi | "Pelanggan tahu nggak jadwalnya pindah?" | `UpdateSlotRequest`, `SlotController@update` | Tinggi |
| ✅ | 4 | Logika salah | Slot/jadwal yang sudah kedaluwarsa, dan janji yang sudah lewat masih bisa diterima | "... kok masih bisa diterima?" | `PesananController@terima` | Tinggi |
| ✅ | 5 | Kapasitas | Satu mobil bisa di-booking berkali-kali sekaligus | "Satu mobil servis di 3 jadwal?" | `BookingService:348` | Tinggi |
| ✅ | 6 | Kapasitas | Kuota slot sampai 20, padahal mekanik aktif cuma 4 | "Siapa yang ngerjain 20 mobil?" | `StoreSlotRequest`, `UpdateSlotRequest` | Tinggi |
| ✅ | 7 | Kapasitas | Satu mekanik bisa pegang banyak mobil sekaligus | "Mekaniknya punya 5 tangan?" | `TerimaPesananRequest` | Sedang |
| ✅ | 8 | Kapasitas | Jumlah layanan sampai 20 per jenis | "Ganti oli 20 kali untuk 1 mobil?" | `StorePesananRequest:29` | Tinggi |
| ✅ | 9 | Kapasitas | Jam slot bebas (02:00, seharian penuh) dan boleh tumpang tindih | "Bengkel buka jam 2 pagi?" | `StoreSlotRequest`, `UpdateSlotRequest` | Tinggi |
| ✅ | 10 | Kapasitas | Pemakaian sparepart sampai 999 per pesanan | "999 busi untuk 1 mobil?" | `CatatSparepartRequest:18` | Sedang |
| ✅ | 11 | Kapasitas | Target deadline tanpa batas atas, tahun 2099 diterima | "Deadline 70 tahun lagi?" | `TerimaPesananRequest`, `RescheduleDeadlineRequest` | Rendah |
| ✅ | 12 | Alur tidak tuntas | Pembayaran tidak ada; pesanan bisa selesai tanpa bayar; nota bisa dibuka di pesanan ditolak | "Bayarnya gimana?" | `NotaController`, route | Siapkan jawaban |
| ✅ | 13 | Alur tidak tuntas | Layanan dan harga tidak bisa dikelola dari web | "Kalau harga naik, ubahnya di mana?" | `routes/web.php` | Siapkan jawaban |
| ✅ | 14 | Alur tidak tuntas | Tidak ada alih tugas mekanik, padahal pesan error menyuruh "alihkan" | "Mekanik sakit, mobilnya gimana?" | `MekanikController@destroy` | Siapkan jawaban |
| ✅ | 15 | Alur tidak tuntas | Mekanik yang masih bertugas bisa dinonaktifkan | "Mekanik nonaktif tapi masih kerja?" | `MekanikController@toggle` | Tinggi |
| ✅ | 16 | Alur tidak tuntas | Tabel keluhan tambahan ada, tapi fiturnya tidak ada | "Tabel ini dipakai di mana?" | `tb_keluhan_tambahan` | Rendah |
| ✅ | 17 | Alur tidak tuntas | Admin tidak bisa melihat daftar pelanggan dan mobil di web | "Admin cari data pelanggan di mana?" | `routes/web.php` | Sedang |
| ✅ | 18 | Validitas data | No HP pelanggan tidak divalidasi ("abc" diterima), tidak konsisten dengan no HP mekanik | "No HP isinya huruf?" | `RegisterRequest`, `UpdateProfilRequest` | Sedang |
| ✅ | 19 | Validitas data | Format plat bebas; edit plat ikut mengubah nota lama | "Nota lama kok platnya berubah?" | `StoreMobilRequest`, `UpdateMobilRequest` | Sedang |
| ✅ | 20 | Kualitas | CRUD mekanik dan sparepart web tidak punya test | "Buktinya fitur ini jalan?" | `tests/Feature/Admin/` | Rendah |

## Ringkasan Progres

- Total temuan: 20
- Sudah dikerjakan: **20**
- Belum tuntas: **0**

### Bukti per temuan (dicek 2026-11-11)

| No | Keadaan | Bukti di kode |
|---:|---------|---------------|
| 1 | Pendapatan hanya dari pembayaran lunas menurut tanggal bayar | `ReportService`, `LaporanTest`, `ReportTest` |
| 2 | Rasio non-tunai dari `tb_pembayaran` yang dicatat admin | `PembayaranController`, `PembayaranTest` |
| 3 | Jam slot yang sudah punya pesanan aktif tidak bisa diubah, jadi tidak ada jadwal pelanggan yang berpindah diam-diam | `SlotController.php:292`, `SlotScheduleTest::test_jam_slot_yang_sudah_dipesan_tidak_dapat_diubah` |
| 4 | Slot lewat ditolak saat terima; pesanan menunggu yang slotnya lewat ditolak otomatis | `pesanan:kedaluwarsa`, `PesananKedaluwarsaTest` |
| 5 | Satu mobil hanya satu pesanan aktif (`MOBIL_SEDANG_DIPESAN`) | `BookingService`, `PesananBookingTest` |
| 6 | Kuota slot mengikuti jumlah mekanik aktif | `SlotJadwal::jumlahMekanikAktif`, `SlotKapasitasJamTest` |
| 7 | Satu mobil 1 sampai 3 mekanik; mekanik tidak bisa memegang dua mobil di slot yang sama atau saat sedang mengerjakan mobil lain | `PenugasanMekanikService::pastikanTidakBentrok`, `MekanikPenugasanTest` |
| 8 | Satu layanan maksimal 1 per pesanan | `PesananController.php:261`, `PesananCrudTest` |
| 9 | Jam slot dalam jam operasional 08:30 sampai 17:30, tidak tumpang tindih | `config/app.php` `jam_buka`/`jam_tutup`, `SlotWaktuTest` |
| 10 | Pemakaian sparepart maksimal 50 per pencatatan | `Sparepart::JUMLAH_PAKAI_MAKS`, `GerbangStatusRincianTest` |
| 11 | Target deadline maksimal 30 hari ke depan | `DeadlineService::TARGET_MAKS_HARI`, `RescheduleTest` |
| 12 | Admin mencatat pembayaran lunas setelah pesanan selesai (bayar di bengkel, tanpa payment gateway); nota menampilkan Lunas atau Belum dibayar; aplikasi hanya membuka nota untuk pesanan selesai | `PembayaranController`, `PembayaranTest`, `nota_detail_bagian.dart` |
| 13 | Menu Layanan di web: tambah, ubah, cari, 15 per halaman, nonaktifkan; hapus hanya bila belum pernah dipesan. Harga baru tidak mengubah pesanan lama karena harga disalin ke rincian. Pemilik hanya melihat | `LayananController`, `LayananTest` |
| 14 | Ganti Penanggung Jawab untuk mekanik yang sakit atau dipindah; pembantu bisa dilepas | `PenugasanMekanikService::gantiPenanggungJawab`, `MekanikPenugasanTest` |
| 15 | Mekanik yang masih bertugas tidak bisa dinonaktifkan atau dihapus | `MekanikController::tolakNonaktifSaatBertugas`, `MasterDataCrudTest` |
| 16 | `tb_keluhan_tambahan` dihapus (tidak pernah diisi). Temuan mekanik dicatat sebagai jasa atau sparepart tambahan beserta alasannya, yang harus disetujui pelanggan sebelum masuk tagihan | `PersetujuanTambahanService`, `PersetujuanJasaTest`, `PersetujuanSparepartTest` |
| 17 | Menu Pelanggan: lihat, cari, ubah, hapus data akun; kendaraan hanya ditampilkan | `PelangganController`, `PelangganTest` |
| 18 | No HP pelanggan 10 sampai 13 angka, sama dengan mekanik | `ValidasiNama::ATURAN_NO_HP` di `RegisterRequest`, `UpdateProfilRequest` |
| 19 | Format plat dirapikan dan dicek (plat standar maupun custom); duplikat dibandingkan tanpa spasi, dan plat dikunci selama ada pesanan aktif kecuali hanya beda spasi. Pesanan menyimpan salinan plat, merk, dan tipe, jadi nota dan riwayat lama tetap menampilkan plat saat servis | `ValidasiNama::normalkanPlat`, `App\Rules\PlatNomor`, `PlatBelumTerdaftar`, `Pesanan::kendaraan()`, `MobilTest` |
| 20 | Test CRUD mekanik dan sparepart | `MasterDataCrudTest` (7 test), `MekanikMultiKeahlianTest` |

*Terakhir diperbarui: 2026-11-11*
