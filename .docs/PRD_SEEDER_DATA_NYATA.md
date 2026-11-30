# PRD Refactor Seeder: Data Demo yang Terlihat Nyata

Ditulis 30 November 2026. Web: Alif. Mobile: tidak berubah. Menunggu ACC sebelum dikerjakan.
Dokumen ini mengatur penggantian data contoh di seeder agar demo publik memakai identitas yang
wajar, konsisten, dan mudah diceritakan.

## 1. Masalah

Seeder sekarang memakai domain email yang jelas karangan dan nama staf placeholder:

- pelanggan: `budi@example.com`, `siti@example.com`, `rian@example.com`, `agus@example.com`;
- staf: `admin@pmm-auto.test` dengan nama "Alif Admin", `pemilik@pmm-auto.test` dengan nama
  "Pemilik Bengkel";
- nomor HP staf berurutan `081200000001` dan `081200000002`;
- alamat pelanggan tanpa kota, misalnya hanya "Jl. Melati No. 12".

Saat dijelaskan di depan dosen atau publik, data itu terbaca sebagai contoh yang belum dipikirkan.
Selain itu, `@example.com` tidak bisa menerima email, sehingga alur OTP tidak bisa didemokan
memakai akun seeder.

## 2. Keputusan

| Aspek | Keputusan |
|---|---|
| Email pelanggan | `@gmail.com`, memakai nama lengkap |
| Email staf | `@pmm-automotive.com` |
| Nama pelanggan | tetap (sudah wajar) |
| Nama staf | diganti nama orang biasa, bukan placeholder |
| Password demo | tetap `password`, hanya untuk database demo |
| Cakupan | seeder, dokumen demo, dan test yang bergantung akun demo |

## 3. Data baru

### 3.1 Akun staf

| Peran | Nama | Email | No HP |
|---|---|---|---|
| Admin | Rahmat Hidayat | `rahmat.hidayat@pmm-automotive.com` | `081311002244` |
| Pemilik | Sutrisno Hadi | `sutrisno.hadi@pmm-automotive.com` | `081298330077` |

### 3.2 Akun pelanggan

| Nama | Email | No HP | Alamat |
|---|---|---|---|
| Budi Santoso | `budi.santoso@gmail.com` | `081234567890` | Jl. Melati No. 12, Bekasi 17111 |
| Siti Aminah | `siti.aminah@gmail.com` | `081298765432` | Jl. Anggrek No. 3, Depok 16411 |
| Rian Pratama | `rian.pratama@gmail.com` | `081377788899` | Jl. Soekarno Hatta No. 88, Bandung 40286 |
| Agus Setiawan | `agus.setiawan@gmail.com` | `081388899900` | Jl. Mawar No. 17, Jakarta Timur 13410 |

No HP pelanggan tidak berubah. Hanya alamat ditambah kota dan kode pos.

### 3.3 Data yang tidak berubah

- Mekanik: Andi Wijaya, Joko Susilo, Hendra Gunawan, Bayu Setiawan beserta keahliannya.
- Mobil dan plat: 9 kendaraan seperti sekarang (`N 1234 AB` Budi, `B 1717 AG` Agus, dst).
- Layanan: 9 jenis layanan, termasuk "Pasang Kaca Film" yang nonaktif.
- Sparepart: 8 item beserta stok dan stok minimal.
- Metode bayar: Transfer Bank BRI, Tunai di Bengkel, Garansi.
- Jumlah dan status pesanan: 16 pesanan seperti sekarang.
- Semua tanggal relatif terhadap hari seed, agar cerita "hari ini −2", "+1", dan seterusnya tetap
  berlaku.

## 4. Aturan

- Password tetap `password`. Akun ini **hanya** untuk database demo; `db:seed` penuh dilarang di
  server produksi (sudah tertulis di `.docs/DEPLOY_SERVER.md:50`).
- Semua nama orang fiktif. Jangan memakai nama tokoh publik, pejabat, atau orang sungguhan.
- Alamat `@gmail.com` tidak dijamin bisa menerima email. Untuk menguji OTP, pakai satu alamat yang
  benar-benar bisa dibuka tim, bukan akun seeder pelanggan.
- Email hanya ditulis sekali, di `UserSeeder`, lalu dipakai ulang oleh seeder lain dan test.
- Seeder dijalankan lewat `migrate:fresh --seed`. Seeder memakai `create()`, jadi database harus
  bersih dulu; menjalankan seeder dua kali tanpa fresh akan memicu email bentrok.
- Nama domain aplikasi dan nama tabel tidak berubah. Ini hanya data contoh.

## 5. Rancangan kode

### 5.1 `database/seeders/UserSeeder.php`

Tambahkan konstanta email publik di kelas, lalu pakai di array user:

```php
public const EMAIL_ADMIN = 'rahmat.hidayat@pmm-automotive.com';
public const EMAIL_PEMILIK = 'sutrisno.hadi@pmm-automotive.com';
public const EMAIL_BUDI = 'budi.santoso@gmail.com';
public const EMAIL_SITI = 'siti.aminah@gmail.com';
public const EMAIL_RIAN = 'rian.pratama@gmail.com';
public const EMAIL_AGUS = 'agus.setiawan@gmail.com';
```

Ganti nama staf, nomor HP staf, email semua akun, dan alamat pelanggan sesuai §3. Password demo
tetap memakai `PASSWORD_DEMO`.

### 5.2 `database/seeders/MobilSeeder.php`

Ganti pencarian user berdasarkan string email menjadi konstanta:

```php
$budi = User::where('email', UserSeeder::EMAIL_BUDI)->firstOrFail();
```

Lakukan hal yang sama untuk Siti, Rian, dan Agus.

### 5.3 Seeder lain

Tidak diubah, kecuali bila ada yang merujuk nama staf. `PesananSeeder` merujuk pelanggan lewat email;
ikuti pola konstanta yang sama.

### 5.4 Test

Tiga file yang bergantung pada data seeder. Sebaiknya test memakai konstanta seeder, bukan string
baru, supaya tidak mudah basi:

| File | Bagian yang diperbarui |
|---|---|
| `tests/Feature/DemoSeederTest.php` | email Budi dan Agus (baris 23, 26) |
| `tests/Feature/Api/V1/DashboardTest.php` | email Budi, Siti, admin, pemilik (baris 21-22, 144, 157, 163); asersi nama `Budi Santoso` tidak berubah |
| `tests/Feature/Api/V1/AuthTest.php` | email dan password demo (baris 197-207) |

Test lain membuat datanya sendiri lewat factory atau `Model::create`, jadi tidak terpengaruh.

## 6. Dampak dokumen

| Dokumen | Bagian yang disamakan |
|---|---|
| `API.md` | tabel akun demo (baris 62-70) |
| `.docs/SKRIP_DEMO.md` | tabel akun demo (baris 51-61) |
| `.docs/NASKAH_VIDEO.md` | email admin dan pemilik (baris 28-29) |
| `.docs/status_implementasi.md` | tabel akun demo (baris 319-327) |
| `.docs/PRD_FITUR_TERTUNDA.md` | catatan `pemilik@pmm-auto.test` (baris 634) |
| `.docs/PRD_VERIFIKASI_OTP_EMAIL.md` | catatan alamat yang bisa menerima email (baris 334-336) |

Opsional: `.env.example` baris 94 `MAIL_FROM_ADDRESS="hello@example.com"` diganti
`no-reply@pmm-automotive.com` agar contoh konfigurasi tidak memakai domain contoh.

## 7. Exception flow

| Skenario | Perilaku sistem | Status |
|---|---|---|
| `migrate:fresh --seed` dijalankan dua kali | Aman: fresh membersihkan tabel dulu. Tanpa fresh, `create()` gagal karena email unik | sudah ada |
| Email baru dipakai untuk akun lain yang sudah ada | `firstOrFail()` gagal atau data ganda; dicegah oleh seed yang bersih | rencana |
| Test masih memakai email lama | Test gagal jelas di baris yang menyebut email; diperbarui di §5.4 | rencana |
| OTP dikirim ke `@gmail.com` seeder | Tidak sampai; uji OTP memakai inbox tim | rencana |
| Seeder dijalankan di server produksi | Dilarang; peringatan sudah ada di `DEPLOY_SERVER.md` | sudah ada |
| Nama staf baru bentrok dengan nama mekanik | Tidak, daftar mekanik terpisah | sudah ada |
| PDF laporan menampilkan nama pemilik | Mengikuti nama user pemilik yang login, jadi berubah otomatis | rencana |
| Data lama di database lokal belum di-seed ulang | Masih memakai email lama sampai `migrate:fresh --seed` dijalankan | ditunda: keputusan operator |

## 8. Skala UI

Tidak ada layar baru. Perubahan hanya isi data.

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Daftar pelanggan | 4 pelanggan seeder, ratusan di produksi | Cari + 15 per halaman (tidak berubah) | Email lebih panjang, kolom tetap terbaca |
| Daftar mekanik | 4 mekanik | Tabel tanpa halaman | Jumlah tetap |
| Daftar pesanan | 16 pesanan demo | Filter status + 15 per halaman | Tidak berubah |
| PDF laporan | Nama pemilik di kop | Teks satu baris | Nama manusia biasa, bukan placeholder |

## 9. Bukti visual

| Jalur | Dilihat di | Hasil |
|---|---|---|
| Login web admin dengan akun baru | Browser | [not verified] |
| Login web pemilik, buka Laporan, unduh PDF: nama pemilik tampil benar | Browser dan PDF viewer | [not verified] |
| Login aplikasi dengan akun Budi baru | Emulator | [not verified] |
| Halaman Pelanggan menampilkan email dan alamat baru | Browser | [not verified] |
| Dashboard pesanan milik Budi dan Agus tetap benar | Browser | [not verified] |
| `migrate:fresh --seed` di database demo berjalan tanpa error | Terminal | [not verified] |

## 10. Selesai bila

- Tidak ada `@example.com`, `@example.test`, atau `@pmm-auto.test` di `database/seeders/`.
- Email hanya ditulis di `UserSeeder` dan dipakai ulang lewat konstanta.
- `php artisan migrate:fresh --seed` di database demo selesai tanpa error.
- `php artisan test --compact` hijau, termasuk `DemoSeederTest`, `DashboardTest`, `AuthTest`.
- Login web (admin dan pemilik) serta login aplikasi (Budi) memakai akun baru berhasil.
- PDF laporan menampilkan nama pemilik baru.
- Dokumen di §6 memakai email yang sama dengan seeder.
- Tabel §9 terisi, bukan `[not verified]`.
