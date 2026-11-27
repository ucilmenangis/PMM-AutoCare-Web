# PRD Status OTP Registrasi Mobile dan Rencana Mengaktifkannya

Ditulis 27 November 2026. Web: Alif. Mobile: Ucil. Menunggu ACC ucil sebelum dijalankan.
Dokumen ini mencatat keadaan sebenarnya fitur verifikasi email OTP, khususnya untuk registrasi,
lalu merancang langkah mengaktifkannya.

## 1. Masalah

Ada anggapan bahwa OTP registrasi belum dikerjakan di aplikasi mobile dan yang selesai baru lupa
password serta ganti email. Pemeriksaan ke kode menunjukkan sebaliknya: **ketiga alur sudah
terpasang** di backend dan mobile.

Penyebab OTP registrasi tidak terasa saat demo adalah satu baris konfigurasi:
`config/app.php` menulis `'otp_aktif' => env('OTP_AKTIF', false)`. Selama flag itu `false`,
`POST auth/register` langsung mengembalikan token tanpa mengirim kode, sehingga layar kode tidak
pernah muncul.

Akibat kalau dibiarkan:

- status fitur di dokumen dan di demo berbeda dengan kenyataan kode;
- tidak ada catatan resmi apa yang harus dilakukan supaya OTP benar-benar menyala;
- pekerjaan yang sebenarnya tersisa (aktivasi dan uji) tidak pernah dijadwalkan.

## 2. Status per alur

| Alur | Backend | Mobile | Perilaku saat `OTP_AKTIF=false` | Bukti |
|---|---|---|---|---|
| `daftar` | `register` kirim OTP tanpa token, `verifikasiOtp` terbitkan token, `kirimUlangOtp` | `register_screen` pindah ke `verifikasi_email_screen` | Akun langsung dibuat dan dapat token, kode tidak diminta | `AuthController.php:36-98`; mobile commit `24c54de` |
| `reset_password` | `lupaPassword` kirim kode, `resetPassword` ganti password dan cabut token | `lupa_password_screen` tiga langkah | Endpoint membalas 404 `FITUR_NONAKTIF` | `AuthController.php:208-271`; `routes/api.php:34-35` |
| `ganti_email` | `update` simpan ke `email_baru` lalu kirim kode, `verifikasiEmail`, `batalkanEmailBaru` | `profil_bagian_email` | Email baru langsung tersimpan, tanpa kode | `ProfilController`; `routes/api.php:64-65` |

Bukti kode mobile (`D:\Kuliah Sems 3 - Web Application\Workshop\PMM-AutoCare-Mobile`):

- `lib/features/auth/register_screen.dart:95-97` mengganti layar ke `VerifikasiEmailScreen`
  setelah daftar berhasil.
- `lib/features/auth/verifikasi_email_screen.dart:1` menjelaskan layar kode dipakai setelah
  daftar atau saat login ditolak karena email belum diverifikasi.
- `lib/features/auth/auth_repository.dart:21,49` membaca `status: menunggu_verifikasi` lalu
  memanggil `POST auth/verifikasi-otp`.
- Commit teratas branch `main`: `24c54de feat: verifikasi email OTP, lupa password, dan ganti
  email di profil`.

Bukti backend: `tests/Feature/Api/V1/VerifikasiOtpTest.php` menambah kasus daftar tanpa token,
login ditolak sebelum verifikasi, dan kode benar menerbitkan token;
`tests/Feature/Api/V1/GantiEmailOtpTest.php` menambah kasus ganti email.

Kesimpulan: **yang belum adalah aktivasi dan pengujian ulang, bukan pembuatan fitur.**

## 3. Aturan yang berlaku

Aturan diambil dari `.docs/PRD_VERIFIKASI_OTP_EMAIL.md` dan berlaku sama untuk registrasi:

- Kode 6 angka, disimpan sebagai hash, berlaku 10 menit.
- Maksimal 5 kali salah; percobaan yang melewati batas menghanguskan kode.
- Sekali pakai: kode yang sudah benar tidak bisa dipakai lagi.
- Jeda 60 detik antar permintaan, batas kirim per jam dan per hari.
- Satu email dan satu keperluan hanya punya satu kode aktif.
- Login ditolak `EMAIL_BELUM_VERIFIKASI` selama `email_verified_at` kosong.

## 4. Rencana lanjutan

Urutan kerja, dikerjakan setelah ACC:

- [ ] Periksa `.env` server: `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
      `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`. Kirim satu email percobaan.
- [ ] Pastikan tabel `tb_otp_email` dan kolom `tb_user.email_baru` sudah ada di server
      (`php artisan migrate --force` bila belum).
- [ ] Isi akun lama: pelanggan yang `email_verified_at` kosong akan tertahan di login setelah flag
      aktif. Tentukan satu langkah: isi tanggalnya lewat seeder/command, atau minta mereka
      memakai "Lupa password" yang sekaligus memverifikasi.
- [ ] Set `OTP_AKTIF=true` di `.env` server, lalu `php artisan config:clear`.
- [ ] Uji di emulator dengan APK rilis yang memuat commit `24c54de`.
- [ ] Perbarui `.docs/status_implementasi.md`, `.docs/EXCEPTION_FLOW_DAN_UI.md`, dan
      `.docs/SKRIP_DEMO.md`; langkah demo registrasi berubah menjadi dua tahap.
- [ ] Putuskan apakah flag tetap `false` saat presentasi. Bila ya, tulis alasannya di
      `SKRIP_DEMO.md` agar tidak terbaca sebagai fitur yang belum jadi.

## 5. Kontrak endpoint

| Endpoint | Metode | Aktif saat flag mati | Keterangan |
|---|---|---|---|
| `auth/register` | POST | Ya, jalur lama | Dengan flag aktif membalas `status: menunggu_verifikasi`, tanpa token |
| `auth/verifikasi-otp` | POST | 404 `FITUR_NONAKTIF` | Kode `daftar` benar menerbitkan token |
| `auth/kirim-ulang-otp` | POST | 404 `FITUR_NONAKTIF` | Keperluan `daftar`, `reset_password`, `ganti_email` |
| `auth/lupa-password` | POST | 404 `FITUR_NONAKTIF` | Pesan netral: tidak membocorkan email terdaftar |
| `auth/reset-password` | POST | 404 `FITUR_NONAKTIF` | Mencabut semua token pelanggan |
| `profil/verifikasi-email` | POST | 404 `FITUR_NONAKTIF` | Menukar `email_baru` menjadi `email` |
| `profil/batalkan-email-baru` | POST | 404 `FITUR_NONAKTIF` | Menghanguskan kode `ganti_email` |

Kode galat yang sudah dipakai (`KodeVerifikasiService::periksa`,
`AuthController::fiturNonaktif`):

| Kode | HTTP | Kapan |
|---|---|---|
| `EMAIL_BELUM_VERIFIKASI` | 403 | login sebelum email diverifikasi |
| `OTP_SALAH` | 422 | kode tidak cocok, membawa sisa percobaan |
| `OTP_KEDALUWARSA` | 422 | lewat 10 menit atau kode tidak ada |
| `OTP_TERPAKAI` | 422 | kode sudah dipakai |
| `OTP_BATAS_PERCOBAAN` | 422 | lima kali salah |
| `OTP_TUNGGU` | 429 | belum lewat jeda 60 detik |
| `OTP_BATAS_KIRIM` | 429 | melewati batas kirim per jam atau per hari |
| `FITUR_NONAKTIF` | 404 | endpoint OTP dipanggil saat `OTP_AKTIF=false` |

## 6. Exception flow

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Flag `OTP_AKTIF=false`, registrasi | Akun dibuat, token langsung terbit, layar kode tidak muncul | sudah ada (`test_flag_mati_memakai_perilaku_lama`) |
| Flag aktif, registrasi | Akun dibuat dengan `email_verified_at` null, kode dikirim, tanpa token | sudah ada (`test_daftar_mengirim_kode_tanpa_mengembalikan_token`) |
| Login sebelum verifikasi | 403 `EMAIL_BELUM_VERIFIKASI`, layar kode dibuka dengan email terisi | sudah ada |
| Kode salah | 422 `OTP_SALAH` + sisa percobaan, kode belum hangus | sudah ada |
| Lima kali salah | Kode hangus, `OTP_BATAS_PERCOBAAN`, pelanggan minta kirim ulang | sudah ada |
| Kode lewat 10 menit | 422 `OTP_KEDALUWARSA` | sudah ada |
| Kode dipakai dua kali | Pemakaian kedua 422 `OTP_TERPAKAI` | sudah ada |
| Minta kode sebelum 60 detik | 429 `OTP_TUNGGU` + `tunggu_detik` | sudah ada |
| Email tak terdaftar di Lupa password | Respons 200 yang sama, tidak ada email terkirim | sudah ada |
| Akun lama `email_verified_at` kosong saat flag dinyalakan | Login tertahan `EMAIL_BELUM_VERIFIKASI` sampai diverifikasi atau password direset | belum: perlu keputusan di §4 |
| SMTP gagal waktu kirim | Registrasi gagal setelah akun terbuat, atau error 500; pelanggan bisa minta kirim ulang | belum: perlu dicek saat aktivasi |
| Admin isi password baru lewat panel | Tetap jalan tanpa OTP, semua token dicabut | sudah ada (`PelangganController::update`) |

## 7. Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Kotak kode OTP | Selalu 6 digit | Enam kotak angka dengan fokus otomatis | Jumlah tetap, tidak perlu combobox |
| Hitung mundur kirim ulang | 1 angka detik (0-60) | Teks "Kirim ulang (52 dtk)" lalu tombol aktif | Mencegah spam tanpa pesan galat |
| Pilihan keperluan kode | 3 keperluan tetap | Ditentukan layar, bukan dipilih pengguna | Pengguna tidak perlu tahu nama internal |
| Daftar email | 1 email per akun | Ditampilkan sebagai teks, tidak bisa dipilih | Sesuai data yang ada |

## 8. Bukti visual

| Jalur | Dilihat di | Hasil |
|---|---|---|
| Registrasi dengan flag aktif: form daftar lalu layar kode | Emulator, APK rilis | [not verified] |
| Kode salah satu kali: sisa percobaan tampil | Emulator | [not verified] |
| Kirim ulang sebelum 60 detik: tombol nonaktif + hitung mundur | Emulator | [not verified] |
| Kode benar: masuk ke beranda | Emulator | [not verified] |
| Login akun belum terverifikasi: layar kode terbuka | Emulator | [not verified] |
| Lupa password tiga langkah lalu masuk dengan password baru | Emulator | [not verified] |
| Ganti email di Profil: status menunggu, kode, lalu email berubah | Emulator | [not verified] |
| Flag `OTP_AKTIF=false`: registrasi langsung masuk tanpa kode | Emulator | [not verified] |

## 9. Selesai bila

- Registrasi dengan `OTP_AKTIF=true` meminta kode dan token baru terbit setelah kode benar.
- Login akun belum terverifikasi menampilkan layar kode, bukan pesan "hubungi admin".
- Ketiga alur teruji di emulator dengan APK rilis dan hasilnya mengisi tabel §8, bukan
  `[not verified]`.
- Keputusan soal flag saat presentasi dan penanganan akun lama tertulis di
  `SKRIP_DEMO.md` dan `.docs/status_implementasi.md`.
- `php artisan test --compact tests/Feature/Api/V1/VerifikasiOtpTest.php
  tests/Feature/Api/V1/GantiEmailOtpTest.php` lulus.
