# PRD Verifikasi OTP lewat Email (SMTP Gmail)

Ditulis 21 November 2026. Usulan Alif, menunggu ACC ucil. **Web: Alif. Mobile: Ucil.**
Menggantikan alur "lupa password hubungi admin" (keputusan 4 November 2026) dengan kode OTP
yang dikirim lewat email. Jalur admin tetap ada sebagai cadangan.

## 1. Masalah

Sekarang pelanggan yang lupa password hanya melihat layar "Hubungi admin bengkel PMM AutoCare"
dan harus menelepon atau datang. Akibatnya:

- pelanggan menunggu jam kerja bengkel walau hanya butuh ganti password;
- admin harus mencocokkan nama dan no HP secara manual;
- tidak ada verifikasi bahwa yang meminta memang pemilik email tersebut.

Email pelanggan sudah tersimpan di `tb_user.email` (wajib dan unik), dan kolom
`email_verified_at` sudah ada tetapi belum pernah dipakai. `config/auth.php` juga sudah punya
tabel `password_reset_tokens`. Jadi tinggal dipakai.

## 2. Alur

```mermaid
flowchart LR
  R[Daftar] --> O1[Kirim OTP ke email]
  O1 --> V[Masukkan kode OTP]
  V -->|benar| L[Bisa login]
  V -->|salah 5x| B[Minta kirim ulang]
  F[Lupa password] --> O2[Kirim OTP ke email]
  O2 --> P[Buat password baru]
  P --> L
  E[Ganti email di Profil] --> O3[Kirim OTP ke email baru]
  O3 --> E2[Email berubah setelah kode benar]
```

Tiga keperluan OTP:

| Keperluan | Kapan | Email tujuan |
|---|---|---|
| `daftar` | setelah `POST auth/register` | email yang didaftarkan |
| `reset_password` | pelanggan menekan "Lupa password?" | email akun |
| `ganti_email` | pelanggan mengubah email di Profil | email **baru** |

OTP **tidak** diminta saat login. Login harian tetap memakai email dan password saja; kode hanya
muncul di tiga kejadian di atas (keputusan 21 November 2026).

## 3. Aturan

### 3.1 Kode OTP

- 6 angka, disimpan dalam bentuk **hash** (`Hash::make`), tidak pernah dikembalikan di respons API.
- Berlaku **10 menit**. Setelah lewat, kode tidak bisa dipakai dan pelanggan minta kirim ulang.
- **Maksimal 5 kali salah**; percobaan ke-6 langsung menghanguskan kode dan pelanggan harus
  minta kirim ulang.
- Sekali pakai: setelah berhasil dipakai, `terpakai_at` diisi dan kode tidak bisa dipakai lagi.
- Satu email + satu keperluan hanya punya **satu kode aktif**; minta kode baru menghanguskan
  kode lama.
- Jeda **60 detik** antar permintaan kode untuk email yang sama; maksimal **5 kode per jam** per
  email dan per IP.

### 3.2 Verifikasi saat daftar

- `POST auth/register` **tidak lagi** mengembalikan token. Akun dibuat dengan
  `email_verified_at = null`, lalu kode dikirim.
- Respons 201 berisi `status: "menunggu_verifikasi"`, `email`, dan `kedaluwarsa_at`.
- Login ditolak `EMAIL_BELUM_VERIFIKASI` (403) dengan pesan "Verifikasi email dulu. Kode sudah
  dikirim ke email Anda."
- Setelah OTP benar, `email_verified_at` diisi, token diterbitkan, dan pelanggan langsung masuk.
- Akun lama (seeder, admin, pemilik) sudah punya `email_verified_at`, jadi tidak terdampak.

### 3.3 Lupa password

- Layar "Lupa password?" diganti dari pesan hubungi admin menjadi form email.
- Respons selalu **sama** baik email terdaftar maupun tidak ("Kode dikirim bila email terdaftar"),
  supaya tidak bisa dipakai menebak email siapa yang ada.
- Setelah OTP benar, pelanggan memasukkan password baru (minimal 8 karakter, sama dengan aturan
  daftar). Semua token Sanctum lama dicabut, lalu aplikasi meminta login ulang.
- Kalau email pelanggan sudah tidak bisa diakses, admin **tetap** dapat mengisi password baru
  dari form Ubah Pelanggan di web seperti sekarang.

### 3.4 Ganti email

- Di form Profil, mengisi email baru **tidak langsung** mengubah `tb_user.email`.
- Pelanggan wajib memasukkan password saat ini, lalu OTP dikirim ke email baru.
- Selama belum diverifikasi, email lama tetap dipakai dan aplikasi menampilkan
  "Menunggu verifikasi email baru".
- Email baru ditolak `EMAIL_SUDAH_DIPAKAI` bila sudah dipakai akun lain.

### 3.5 Pengiriman email

| Lingkungan | Mailer | Alasan |
|---|---|---|
| Produksi dan demo | `smtp` Gmail (`smtp.gmail.com:587`, TLS, app password) | email sungguhan sampai ke pelanggan |
| Development lokal | `log` | tidak butuh internet; kode terlihat di `storage/logs/laravel.log` |
| Test otomatis | `Mail::fake()` | test tidak mengirim email dan tidak butuh kredensial |

- Pengirim: `MAIL_FROM_ADDRESS` milik bengkel, nama "PMM AutoCare".
- Kredensial Gmail disimpan di `.env` saja (`MAIL_USERNAME`, `MAIL_PASSWORD`), **tidak** masuk repo
  dan tidak ditulis di dokumen ini.
- Isi email: judul "Kode Verifikasi PMM AutoCare", kode 6 angka ditulis besar, keterangan
  keperluan, masa berlaku 10 menit, dan peringatan "jangan bagikan kode ini".

## 4. Kontrak API dan data

### Data baru

Tabel `tb_otp_email`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id_otp` | bigint PK | |
| `id_user` | bigint nullable | null saat keperluan `daftar` |
| `email` | string 150 | tujuan kode |
| `keperluan` | enum | `daftar`, `reset_password`, `ganti_email` |
| `kode_hash` | string 255 | hasil `Hash::make`, bukan kode asli |
| `kedaluwarsa_at` | timestamp | 10 menit sejak dibuat |
| `percobaan` | tinyint | maksimal 5 |
| `terpakai_at` | timestamp nullable | sekali pakai |
| `diminta_ip` | string 45 | untuk pembatasan per IP |
| `created_at`, `updated_at` | timestamp | |

`tb_user.email_baru` string 150 nullable: menampung email yang menunggu diverifikasi.

Config baru di `config/app.php`:

```
otp_panjang = 6
otp_kedaluwarsa_menit = 10
otp_maks_percobaan = 5
otp_jeda_detik = 60
otp_maks_per_jam = 5
```

### Endpoint

| Method | Endpoint | Body | Keterangan |
|---|---|---|---|
| POST | `/api/v1/auth/register` | sama seperti sekarang | 201 `status: menunggu_verifikasi`, kirim OTP |
| POST | `/api/v1/auth/verifikasi-otp` | `email`, `kode` | 200 token + data pelanggan |
| POST | `/api/v1/auth/kirim-ulang-otp` | `email`, `keperluan` | 200, tunduk jeda 60 detik |
| POST | `/api/v1/auth/lupa-password` | `email` | 200 selalu sama |
| POST | `/api/v1/auth/reset-password` | `email`, `kode`, `password`, `password_confirmation` | 200, token lama dicabut |
| PUT | `/api/v1/profil` | seperti sekarang, `email` masuk `email_baru` | 200 `email_baru`, kirim OTP |
| POST | `/api/v1/profil/verifikasi-email` | `kode` | 200 email berganti |
| POST | `/api/v1/profil/batalkan-email-baru` | — | 200 `email_baru` dikosongkan |

Endpoint `verifikasi-otp`, `kirim-ulang-otp`, `lupa-password`, dan `reset-password` memakai
middleware `throttle:auth` (10 per menit per IP) plus pembatasan OTP di atas.

### Kode error baru

| Kode | HTTP | Kapan |
|---|---|---|
| `EMAIL_BELUM_VERIFIKASI` | 403 | login sebelum OTP benar |
| `OTP_SALAH` | 422 | kode tidak cocok, `data.sisa_percobaan` |
| `OTP_KEDALUWARSA` | 422 | lewat 10 menit, minta kirim ulang |
| `OTP_TERPAKAI` | 422 | kode sudah dipakai |
| `OTP_BATAS_PERCOBAAN` | 422 | 5 kali salah, minta kirim ulang |
| `OTP_TUNGGU` | 429 | belum 60 detik, `data.tunggu_detik` |
| `OTP_BATAS_KIRIM` | 429 | lebih dari 5 permintaan per jam |
| `EMAIL_SUDAH_DIPAKAI` | 422 | email baru milik akun lain |

## 5. Tugas web (Alif)

- [ ] Migration `tb_otp_email` + kolom `tb_user.email_baru`; model `OtpEmail` dengan helper
      `aktif()`, `hanguskan()`, dan scope `untukEmail()`. Kode disimpan `Hash::make`.
- [ ] `OtpService` (nama domain: `KodeVerifikasiService`) berisi `kirim(email, keperluan, ?user)`,
      `periksa(email, keperluan, kode)`, dan `bersihkanKedaluwarsa()`. Semua aturan di §3.1 ada di
      sini, bukan di controller.
- [ ] Mailable `KodeVerifikasiMail` + view email (teks dan HTML sederhana, tanpa gambar eksternal).
- [ ] Command `otp:bersihkan` (hapus kode kedaluwarsa dan terpakai lebih dari sehari), dijadwalkan
      harian di `routes/console.php`.
- [ ] `AuthController`: `register` berhenti mengirim token, tambah `verifikasiOtp`, `kirimUlangOtp`,
      `lupaPassword`, `resetPassword`. `login` menolak `EMAIL_BELUM_VERIFIKASI`.
- [ ] `ProfilController`: `update` memindahkan email baru ke `email_baru` dan mengirim OTP ke alamat
      itu, tanpa mengubah `tb_user.email`; tambah `verifikasiEmail` dan `batalkanEmailBaru`.
- [ ] `UpdateProfilRequest` menolak email yang sudah dipakai; `email` tidak lagi langsung disimpan.
- [ ] `config/app.php` nilai OTP, `config/mail.php` tetap, `.env.example` diberi contoh SMTP Gmail
      dengan komentar (tanpa kredensial asli).
- [ ] Rate limiter `otp` di `AppServiceProvider` (per email + per IP).
- [ ] Cabut semua token saat reset password dan saat email berganti; catat riwayat bila email
      pelanggan berubah dari panel admin.
- [ ] Test: lengkap di §7. Semua memakai `Mail::fake()` dan `Notification::fake()`.
- [ ] `konsep_api.md`, `API.md`, `EXCEPTION_FLOW_DAN_UI.md`, `SKRIP_DEMO.md`, dan
      `PRD_FITUR_TERTUNDA.md` (butir "reset password tanpa email" sudah tidak berlaku) diperbarui.

## 6. Tugas mobile (Ucil)

- [ ] Layar daftar: setelah kirim, langsung ke layar **Masukkan Kode** (6 kotak angka). Salah
      menampilkan sisa percobaan; tombol "Kirim ulang" aktif setelah 60 detik dengan hitungan mundur.
- [ ] Layar login: bila `EMAIL_BELUM_VERIFIKASI`, arahkan ke layar kode tanpa mengosongkan isian.
      Login biasa (email dan password) tidak pernah meminta kode.
- [ ] Layar "Lupa password?" menggantikan dialog "Hubungi admin": form email, lalu layar kode,
      lalu form password baru dan konfirmasi.
- [ ] Profil: setelah menyimpan email baru, tampil status "Menunggu verifikasi email baru" dan
      tombol "Masukkan kode" serta "Batalkan".
- [ ] Semua pesan error baru (§4) ditampilkan dengan kalimat Indonesia yang jelas; kode OTP tidak
      pernah ditulis ke log aplikasi.

## 7. Exception flow

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Kode salah | 422 `OTP_SALAH` + sisa percobaan; tidak menghanguskan kode sampai percobaan ke-5 | rencana |
| Kode lewat 10 menit | 422 `OTP_KEDALUWARSA`; pelanggan minta kirim ulang | rencana |
| Kode dimasukkan dua kali | Pemakaian kedua ditolak `OTP_TERPAKAI` | rencana |
| Lima kali salah | Kode dihanguskan, `OTP_BATAS_PERCOBAAN`, kirim ulang | rencana |
| Minta kode sebelum 60 detik | 429 `OTP_TUNGGU` + `tunggu_detik` | rencana |
| Minta kode berulang (spam) | Maksimal 5 per jam per email dan per IP, lalu 429 `OTP_BATAS_KIRIM` | rencana |
| Email tidak terdaftar di Lupa password | Respons sama seperti email terdaftar; tidak ada kode dikirim | rencana |
| Email pelanggan tidak bisa diakses | Admin tetap mengisi password baru dari web, token lama dicabut | sudah ada |
| Dua perangkat memakai kode yang sama | Kode dikunci saat diperiksa; yang kedua `OTP_TERPAKAI` | rencana |
| SMTP Gmail gagal (kuota/ jaringan) | Kode dibatalkan dan pelanggan diminta coba lagi; admin melihat pesan gagal di log, bukan stack trace | rencana |
| Kode kedaluwarsa menumpuk | Command `otp:bersihkan` harian | rencana |
| Pelanggan ganti email ke alamat milik akun lain | 422 `EMAIL_SUDAH_DIPAKAI`; `tb_user.email` tidak berubah | rencana |
| Aplikasi ditutup sebelum verifikasi | Akun tetap `menunggu_verifikasi`; login berikutnya menawarkan kirim ulang | rencana |
| Pelanggan membuka aplikasi berhari-hari kemudian | Login biasa tanpa OTP karena email sudah terverifikasi | rencana |

## 8. Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Kolom kode OTP | 6 angka | Kotak angka terpisah, fokus otomatis | Enam kotak mencegah salah ketik dan mudah dibaca |
| Hitungan jeda kirim ulang | 1 tombol | Tombol mati dengan hitungan 60 detik | Mencegah spam dan menjelaskan kenapa tidak bisa ditekan |
| Daftar kode aktif | 1 per email+keperluan | Tidak ditampilkan ke pengguna | Hanya sistem yang perlu tahu |
| Riwayat kirim OTP (admin) | 5-20 per hari | Tidak dibuat di fase ini | Belum dibutuhkan; log sudah cukup |

## 9. Risiko dan hal yang perlu diputuskan
1. **Kuota Gmail.** Akun Gmail gratis dibatasi sekitar 500 email per hari. Untuk demo dan skripsi
   cukup, tetapi perlu dicatat bila pelanggan bertambah.
2. **Email pelanggan bisa salah.** Tidak ada verifikasi email saat daftar sebelumnya, jadi sebagian
   data demo memakai email contoh (`budi@example.com`) yang tidak bisa menerima email. Seeder perlu
   memakai alamat yang benar-benar bisa dibaca saat demo.
3. **Android tanpa aplikasi email.** Kalau pelanggan tidak punya aplikasi email di ponselnya,
   OTP tidak terbaca. Jalur admin tetap menjadi cadangan.
4. **Rate limit vs demo.** Saat demo, 5 permintaan per jam bisa cepat habis karena demonstrasi
   berulang. Perlu keputusan: nilai lebih longgar untuk `APP_ENV=demo`.
5. **`email_verified_at` akun lama.** Semua akun lama dianggap terverifikasi tanpa pernah dicek.
   Ini disengaja agar tidak memblokir akun yang sudah jalan.
6. **Email lama tidak dikabari saat email akun berganti.** Belum diputuskan apakah alamat lama
   perlu menerima pemberitahuan; usulan: kirim email pemberitahuan setelah perubahan berhasil.

## 10. Selesai bila

- Pelanggan baru daftar, menerima email berisi kode, dan baru bisa masuk setelah kode benar.
- Login berikutnya tidak lagi meminta kode, cukup email dan password.
- Pelanggan lupa password menyelesaikannya sendiri dari aplikasi tanpa menghubungi admin.
- Pelanggan berganti email, dan email baru baru aktif setelah kode benar.
- Kode salah, kedaluwarsa, terpakai, dan spam kirim semuanya ditolak dengan pesan Indonesia yang
  jelas dan tidak membocorkan data akun.
- Admin masih bisa menolong pelanggan yang emailnya tidak bisa diakses.
- Test web dan mobile lulus, `EXCEPTION_FLOW_DAN_UI.md` dan `SKRIP_DEMO.md` diperbarui, dan tidak
  ada kredensial Gmail yang tertulis di repo.
