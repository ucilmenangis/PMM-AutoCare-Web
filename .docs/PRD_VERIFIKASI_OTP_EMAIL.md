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
- Jeda **60 detik** antar permintaan kode untuk email yang sama; maksimal **5 permintaan kirim
  per jam per email** dan **3 per jam per IP** (lihat §3.6 untuk batas anti-serangan). Kirim
  ulang tetap dihitung sebagai satu permintaan, jadi 5 permintaan mencakup kode pertama plus
  kirim ulang.

### 3.2 Verifikasi saat daftar

- `POST auth/register` **tidak lagi** mengembalikan token. Akun dibuat dengan
  `email_verified_at = null`, lalu kode dikirim.
- Respons 201 berisi `status: "menunggu_verifikasi"`, `email`, dan `kedaluwarsa_at`.
- Login ditolak `EMAIL_BELUM_VERIFIKASI` (403) dengan pesan "Verifikasi email dulu. Kode sudah
  dikirim ke email Anda." Urutan cek login: (1) kredensial salah → 401 `UNAUTHENTICATED`;
  (2) bukan pelanggan → 403 `FORBIDDEN`; (3) email belum terverifikasi → 403
  `EMAIL_BELUM_VERIFIKASI`; (4) profil pelanggan tidak ada → 403 `FORBIDDEN`.
- Setelah OTP benar, `email_verified_at` diisi, token diterbitkan, dan pelanggan langsung masuk.
- Akun lama (seeder, admin, pemilik) sudah punya `email_verified_at`, jadi tidak terdampak.
- Semua alamat email dinormalisasi ke huruf kecil (`mb_strtolower(trim(...))`) di titik masuk:
  register, lupa password, kirim ulang, verifikasi OTP, dan ganti email. `login` memakai lookup
  case-insensitive (`whereRaw('LOWER(email) = ?', [...])`) supaya akun lama dengan huruf besar
  tetap bisa masuk.

### 3.3 Lupa password

- Layar "Lupa password?" diganti dari pesan hubungi admin menjadi form email.
- Respons selalu **sama** baik email terdaftar maupun tidak ("Kode dikirim bila email terdaftar"),
  supaya tidak bisa dipakai menebak email siapa yang ada.
- Setelah OTP benar, pelanggan memasukkan password baru (minimal 8 karakter, sama dengan aturan
  daftar). Semua token Sanctum pelanggan itu dicabut (`$user->tokens()->delete()`), lalu aplikasi
  meminta login ulang. Ini yang dimaksud "token lama dicabut" di endpoint `reset-password`.
- Kalau email pelanggan sudah tidak bisa diakses, admin **tetap** dapat mengisi password baru
  dari form Ubah Pelanggan di web seperti sekarang. Jalur admin ini **tidak** memakai OTP (admin
  sudah login dan mengelola akun); saat password diubah, semua token Sanctum pelanggan dicabut.
  Ini satu-satunya bypass verifikasi, dipakai hanya untuk akun yang emailnya tidak bisa diakses.

### 3.4 Ganti email

- Di form Profil, mengisi email baru **tidak langsung** mengubah `tb_user.email`.
- Pelanggan wajib memasukkan password saat ini, lalu OTP dikirim ke email baru.
- Selama belum diverifikasi, email lama tetap dipakai dan aplikasi menampilkan
  "Menunggu verifikasi email baru".
- Email baru ditolak `EMAIL_SUDAH_DIPAKAI` bila sudah dipakai akun lain. Cek dilakukan terhadap
  `tb_user.email` **dan** `tb_user.email_baru` (case-insensitive), supaya dua pelanggan tidak
  bisa mengajukan alamat yang sama dan kode yang diverifikasi belakangan kena error teknis DB.
  Alamat yang sama dengan email lama diterima (tidak ada perubahan) dan **tidak** memicu OTP.
- Saat email baru diverifikasi: `tb_user.email` diisi alamat baru, `email_baru` dikosongkan,
  `email_verified_at` diisi, token yang sedang dipakai **tidak** dicabut (pelanggan tetap login).
- Email lama menerima pemberitahuan singkat "Email akun Anda diganti menjadi ..." supaya pemilik
  lama tahu kalau akunnya dibajak. Tidak ada tautan dan tidak ada kode di pemberitahuan itu.
- Saat `email_baru` masih terisi (menunggu verifikasi), `PUT /profil` berikutnya yang membawa
  alamat baru lain menggantikan `email_baru` lama dan OTP dikirim ulang ke alamat terbaru.
- Jalur admin `Admin\PelangganController::update` **tidak** terikat aturan ini: admin boleh
  mengganti email pelanggan langsung tanpa OTP. Ini jalur bantuan terpisah (lihat §3.3).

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

### 3.6 Batas kirim saat diserang (spam registrasi)

Ancaman: attacker memanggil `auth/register` berulang dengan email acak `@gmail.com`; setiap
panggilan mengirim satu email sungguhan dan membuat satu akun `menunggu_verifikasi`. Tanpa
pengaman tambahan, batas 5 per jam per email tidak berlaku (email selalu baru) dan `throttle:auth`
10 per menit per IP hanya menahan ~600 kirim per jam dari satu IP — cukup untuk menghabiskan kuota
Gmail (~500 per hari) dalam satu jam, apalagi dari banyak IP.

- Batas tambahan dihitung dari baris `tb_otp_email` yang dibuat hari itu:
  - **Kuota harian global 400 email** (`otp_batas_kirim_harian`) ≈ 80% kuota Gmail. Tercapai →
    429 `OTP_KUOTA_HABIS` untuk semua keperluan dan semua alamat, sampai tengah malam berikutnya.
  - **3 pengiriman per jam per IP** (`otp_maks_per_jam_per_ip`, turun dari 10) dan **3 penggantian
    email per hari per akun** (`otp_maks_per_hari_per_user`); pelanggaran → 429 `OTP_BATAS_KIRIM`.
  - **Cooldown daftar per IP 10 menit** (`otp_jeda_daftar_per_ip_menit`): setelah satu register
    **sukses** dari sebuah IP, IP itu tidak boleh mendaftarkan akun baru lagi selama 10 menit.
    Penandanya disimpan di cache (bukan dari baris `tb_otp_email`), supaya **kirim ulang kode**
    tidak ikut memblokir; hanya register sukses yang dicatat. Pelanggaran → 429 `OTP_BATAS_KIRIM`
    dengan `data.tunggu_detik`; akun tidak dibuat. Maksimal 6 daftar per jam per IP dari cooldown
    ini, dipotong 3 per jam oleh batas per IP, dan tidak pernah bisa 3× beruntun.
- Semua batas ini diperiksa **sebelum** membuat akun (register) atau menyimpan perubahan, sehingga
  register yang ditolak **tidak** membuat akun sampah dan tidak mengirim email.
- `lupa-password` dan `kirim-ulang-otp` **hanya mengirim bila akun untuk email itu ada**; tanpa
  akun, respons tetap 200 dengan pesan netral ("Kode dikirim bila email terdaftar"), tanpa email
  keluar. Alamat acak yang tidak terdaftar tidak bisa dipakai menembak SMTP. Kirim ulang tetap
  boleh saat kode lama sudah **kedaluwarsa** (justru itu gunanya), dengan syarat permintaan masih
  relevan: akun belum terverifikasi untuk `daftar`, atau `email_baru` masih cocok untuk `ganti_email`.
- Kuota harian dicatat di log; admin tetap bisa menolong lewat jalur admin (tanpa OTP).
- Captcha (mis. Turnstile) di layar daftar adalah solusi paling kuat untuk serangan ini; tidak
  dikerjakan di skala skripsi, dicatat sebagai perbaikan mendatang (§9).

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

`tb_user.email_baru` string 150 nullable: menampung email yang menunggu diverifikasi. Nilainya
**bukan** target pencarian akun; cek bentrok `EMAIL_SUDAH_DIPAKAI` membaca `tb_user.email` dan
`tb_user.email_baru`, sehingga dua pelanggan tidak bisa mengajukan alamat yang sama.

Config baru di `config/app.php`:

```
otp_panjang = 6
otp_kedaluwarsa_menit = 10
otp_maks_percobaan = 5
otp_jeda_detik = 60
otp_maks_per_jam = 5          # per email
otp_maks_per_jam_per_ip = 3   # per IP (serangan: spam registrasi)
otp_jeda_daftar_per_ip_menit = 10  # cooldown daftar ulang per IP setelah kirim sukses
otp_batas_kirim_harian = 400  # kuota harian global ≈ 80% kuota Gmail
otp_maks_per_hari_per_user = 3  # ganti email per akun per hari
```

### Endpoint

| Method | Endpoint | Body | Keterangan |
|---|---|---|---|
| POST | `/api/v1/auth/register` | sama seperti sekarang | 201 `status: menunggu_verifikasi`, kirim OTP; semua batas §3.6 dicek **sebelum** akun dibuat (register ditolak tidak membuat akun sampah); cooldown daftar per IP 10 menit → 429 `OTP_BATAS_KIRIM` |
| POST | `/api/v1/auth/verifikasi-otp` | `email`, `kode` | 200 token + data pelanggan |
| POST | `/api/v1/auth/kirim-ulang-otp` | `email`, `keperluan` | 200, tunduk jeda 60 detik; hanya mengirim bila akun ada dan permintaan masih relevan (kode kedaluwarsa tetap boleh dikirim ulang) |
| POST | `/api/v1/auth/lupa-password` | `email` | 200 selalu sama; email dikirim **hanya** bila email terdaftar |
| POST | `/api/v1/auth/reset-password` | `email`, `kode`, `password`, `password_confirmation` | 200, token lama dicabut |
| PUT | `/api/v1/profil` | `nama`, `no_hp`, `alamat`, `email` (alamat baru), `password_saat_ini` (wajib saat email berubah) | 200; bila `email` ≠ email lama → simpan ke `email_baru` + kirim OTP ke alamat baru, `tb_user.email` tidak berubah; bila `email` = email lama → langsung disimpan, tanpa OTP |
| POST | `/api/v1/profil/verifikasi-email` | `kode` | 200 `email` berganti jadi `email_baru`, `email_baru` dikosongkan, token tetap aktif |
| POST | `/api/v1/profil/batalkan-email-baru` | — | 200 `email_baru` dikosongkan |

Endpoint yang **mengirim** kode — `auth/register`, `auth/kirim-ulang-otp`, `auth/lupa-password`,
dan `PUT profil` (saat email berubah) — memakai `throttle:auth` (10 per menit per IP). Batas OTP
(5 per jam per email, 3 per jam per IP, kuota harian, 3 ganti email per hari per akun) dihitung di
`KodeVerifikasiService` dari baris `tb_otp_email`, sehingga **hanya pengiriman sukses yang
dihitung** dan percobaan gagal tidak memblokir pelanggan. Cooldown daftar per IP disimpan di cache.
Endpoint verifikasi (`verifikasi-otp`, `reset-password`, `profil/verifikasi-email`) cukup dibatasi
`throttle:auth`; percobaan kode salah dibatasi `percobaan` (§3.1). `batalkan-email-baru` juga
`throttle:auth` biasa. Saat `OTP_AKTIF=false`, endpoint verifikasi membalas 404 `FITUR_NONAKTIF`.

### Kode error baru

| Kode | HTTP | Kapan |
|---|---|---|
| `EMAIL_BELUM_VERIFIKASI` | 403 | login sebelum OTP benar |
| `OTP_SALAH` | 422 | kode tidak cocok, `data.sisa_percobaan` |
| `OTP_KEDALUWARSA` | 422 | lewat 10 menit, minta kirim ulang |
| `OTP_TERPAKAI` | 422 | kode sudah dipakai |
| `OTP_BATAS_PERCOBAAN` | 422 | 5 kali salah, minta kirim ulang |
| `OTP_TUNGGU` | 429 | belum 60 detik, `data.tunggu_detik` |
| `OTP_BATAS_KIRIM` | 429 | lebih dari 3 kirim per jam per IP, 5 per jam per email, 3 ganti email per hari per akun, atau cooldown daftar per IP; `data.tunggu_detik` bila relevan |
| `OTP_GAGAL_KIRIM` | 503 | SMTP gagal mengirim; kode dibatalkan, pelanggan diminta coba lagi |
| `PASSWORD_SAAT_INI_SALAH` | 422 | ganti email tanpa/salah password saat ini |
| `EMAIL_BARU_TIDAK_ADA` | 422 | verifikasi email saat tidak ada `email_baru` yang menunggu |
| `FITUR_NONAKTIF` | 404 | endpoint OTP dipanggil saat `OTP_AKTIF=false` |
| `OTP_KUOTA_HABIS` | 429 | kuota harian global (400) tercapai, semua keperluan ditolak sampai tengah malam |
| `EMAIL_SUDAH_DIPAKAI` | 422 | email baru milik akun lain |

## 5. Tugas web (Alif)

- [ ] Migration `tb_otp_email` + kolom `tb_user.email_baru`; model `OtpEmail` dengan helper
      `aktif()`, `hanguskan()`, dan scope `untukEmail()`. Kode disimpan `Hash::make`.
- [ ] `OtpService` (nama domain: `KodeVerifikasiService`) berisi `kirim(email, keperluan, ?user)`,
      `periksa(email, keperluan, kode)`, `tersisaHariIni()`, `hitungKuotaHariIni()`, dan
      `bersihkanKedaluwarsa()`. Semua aturan di §3.1 dan §3.6 ada di sini, bukan di controller.
      Semua batas (jeda, per jam, cooldown daftar per IP, kuota harian, per hari per akun) dicek
      **sebelum** membuat akun atau mengirim email.
- [ ] Mailable `KodeVerifikasiMail` + view email (teks dan HTML sederhana, tanpa gambar eksternal).
      Mailable `EmailBergantiMail`: pemberitahuan singkat ke alamat lama saat email akun berhasil
      diganti (tidak ada kode/tautan di dalamnya).
- [ ] Command `otp:bersihkan` (hapus kode kedaluwarsa dan terpakai lebih dari sehari), dijadwalkan
      harian di `routes/console.php`.
- [ ] `AuthController`: `register` berhenti mengirim token, tambah `verifikasiOtp`, `kirimUlangOtp`,
      `lupaPassword`, `resetPassword`. `login` menolak `EMAIL_BELUM_VERIFIKASI` sesuai urutan cek
      di §3.2 dan memakai lookup email case-insensitive.
- [ ] `ProfilController`: `update` memindahkan email baru ke `email_baru` (tanpa mengubah
      `tb_user.email`), mengirim OTP ke alamat baru hanya bila alamatnya beda dengan email lama,
      dan memvalidasi `password_saat_ini` saat email berubah; tambah `verifikasiEmail` dan
      `batalkanEmailBaru`. Saat `verifikasiEmail` berhasil, kirim `EmailBergantiMail` ke alamat
      lama; token tetap aktif.
- [ ] `UpdateProfilRequest` menolak email yang sudah dipakai akun lain (`tb_user.email` dan
      `tb_user.email_baru`, case-insensitive); `email` tidak lagi langsung disimpan; `password_saat_ini`
      wajib saat email berubah. Normalisasi email ke lowercase di semua titik masuk (§3.2).
- [ ] `config/app.php` nilai OTP (termasuk `otp_maks_per_jam_per_ip`), `config/mail.php` tetap,
      `.env.example` diberi contoh SMTP Gmail dengan komentar (tanpa kredensial asli) dan tetap
      `MAIL_MAILER=log` untuk development.
- [ ] Batas kirim (5/jam per email, 3/jam per IP, kuota harian, 3/hari per akun) dan cooldown
      daftar per IP dihitung di `OtpService`; tidak ada middleware limiter tambahan. Semua batas
      dicek **sebelum** akun dibuat atau data profil diubah (lihat §4 dan §3.6).
- [ ] Cabut semua token hanya saat reset password dan saat admin mengganti password; ganti email
      via OTP tidak mencabut token. Catat riwayat bila email pelanggan berubah dari panel admin.
- [ ] Test: setiap baris §7 yang berstatus rancangan punya test (kode salah/kedaluwarsa/terpakai,
      batas percobaan, jeda 60 detik, batas kirim, kuota harian, email tidak terdaftar, ganti
      email bentrok, email lama sama dengan email baru, register berulang dengan email acak tidak
      membuat akun saat kuota habis). Semua memakai `Mail::fake()` dan `Notification::fake()`.
- [ ] `.docs/backend/konsep_api.md`, `.docs/Autentikasi_Api.md`, `.docs/EXCEPTION_FLOW_DAN_UI.md`,
      `.docs/SKRIP_DEMO.md`, dan `.docs/PRD_FITUR_TERTUNDA.md` (butir "reset password tanpa email"
      sudah tidak berlaku) diperbarui.

## 6. Tugas mobile (Ucil)

- [x] Layar daftar: setelah kirim, langsung ke layar **Masukkan Kode** (6 kotak angka). Salah
      menampilkan sisa percobaan; tombol "Kirim ulang" aktif setelah 60 detik dengan hitungan mundur.
- [x] Layar login: bila `EMAIL_BELUM_VERIFIKASI`, arahkan ke layar kode tanpa mengosongkan isian.
      Login biasa (email dan password) tidak pernah meminta kode.
- [x] Layar "Lupa password?" menggantikan dialog "Hubungi admin": form email, lalu layar kode,
      lalu form password baru dan konfirmasi.
- [x] Profil: setelah menyimpan email baru, tampil status "Menunggu verifikasi email baru" dan
      tombol "Masukkan kode" serta "Batalkan".
- [x] Semua pesan error baru (§4) ditampilkan dengan kalimat Indonesia yang jelas; kode OTP tidak
      pernah ditulis ke log aplikasi.

**Hasil 26 November 2026 (mobile).** Dicek di emulator dengan APK rilis ke server demo
`OTP_AKTIF=true`, `MAIL_MAILER=log`: daftar lalu kode (salah: "Kode salah. Sisa percobaan 4."),
login akun belum terverifikasi membuka layar kode dengan Kirim ulang langsung aktif, kirim ulang
mengganti kode, ganti email di Profil (kolom "Password saat ini" muncul, kartu "Menunggu
verifikasi email baru", kode benar mengganti email), dan lupa password tiga langkah lalu masuk
dengan password baru. Aplikasi tetap jalan dengan server `OTP_AKTIF=false`: daftar langsung masuk
dan "Lupa password?" kembali ke pesan hubungi admin (`FITUR_NONAKTIF`). Catatan uji: batas
3 kirim per jam per IP cepat habis saat mencoba ulang alur; lupa password yang dibatasi tetap
membalas netral, jadi kode tidak datang tanpa pesan error (sesuai §3.6).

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
| Pelanggan ganti email ke alamat milik akun lain | 422 `EMAIL_SUDAH_DIPAKAI`; `tb_user.email` dan `email_baru` tidak berubah | rencana |
| Dua pelanggan mengajukan alamat email yang sama | Yang kedua ditolak `EMAIL_SUDAH_DIPAKAI` (cek mencakup `email_baru`) | rencana |
| Email baru sama dengan email lama | Disimpan langsung tanpa OTP, token tetap aktif | rencana |
| Email lama menerima pemberitahuan saat akun diganti | `EmailBergantiMail` tanpa kode/tautan | rencana |
| Attacker spam register dengan email acak (satu IP) | Batas 3 kirim/jam/IP dan cooldown 10 menit/IP → 429 `OTP_BATAS_KIRIM`; tidak ada akun/email dibuat setelah batas | rencana |
| Attacker spam register dari banyak IP | Kuota harian 400 → 429 `OTP_KUOTA_HABIS` semua keperluan; terdeteksi di log; jalur admin tetap jalan | rencana |
| Lupa password untuk email tidak terdaftar | Respons 200 netral, tanpa email keluar | rencana |
| Akun disusupi mencoba ganti email berulang | Maks 3 ganti email/hari → 429 `OTP_BATAS_KIRIM` | rencana |
| Aplikasi ditutup sebelum verifikasi | Akun tetap `menunggu_verifikasi`; login berikutnya menawarkan kirim ulang | rencana |
| Pelanggan membuka aplikasi berhari-hari kemudian | Login biasa tanpa OTP karena email sudah terverifikasi | rencana |

## 8. Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Kolom kode OTP | 6 angka | Kotak angka terpisah, fokus otomatis | Enam kotak mencegah salah ketik dan mudah dibaca |
| Hitungan jeda kirim ulang | 1 tombol | Tombol mati dengan hitungan 60 detik | Mencegah spam dan menjelaskan kenapa tidak bisa ditekan |
| Daftar kode aktif | 1 per email+keperluan | Tidak ditampilkan ke pengguna | Hanya sistem yang perlu tahu |
| Riwayat kirim OTP (admin) | 5-20 per hari; saat serangan bisa 400+ | Tidak dibuat di fase ini; kuota harian dicatat di log | Belum dibutuhkan; log sudah cukup |
| Kuota harian hampir habis | 400 email/hari | Alert internal (log), tidak ada layar baru | Pelanggan tidak perlu tahu; admin membaca log |

## 9. Risiko dan hal yang perlu diputuskan
1. **Kuota Gmail.** Akun Gmail gratis dibatasi sekitar 500 email per hari. Untuk demo dan skripsi
   cukup, tetapi perlu dicatat bila pelanggan bertambah.
2. **Email pelanggan bisa salah.** Seeder demo kini memakai alamat yang terlihat nyata (mis.
   `budi.santoso@gmail.com`), tetapi alamat itu tidak dijamin milik tim. Untuk menguji OTP, pakai
   satu inbox yang benar-benar bisa dibuka, bukan akun pelanggan seeder.
3. **Android tanpa aplikasi email.** Kalau pelanggan tidak punya aplikasi email di ponselnya,
   OTP tidak terbaca. Jalur admin tetap menjadi cadangan.
4. **Rate limit vs demo.** Saat demo, 5 permintaan per jam bisa cepat habis karena demonstrasi
   berulang. Diputuskan: nilai tetap (5/jam/email, 3/jam/IP) di semua lingkungan — konsisten dan
   sederhana; demo memakai email yang benar-benar bisa dibaca, dan batas 5 kode cukup untuk
   menceritakan alur.
5. **`email_verified_at` akun lama.** Semua akun lama dianggap terverifikasi tanpa pernah dicek.
   Ini disengaja agar tidak memblokir akun yang sudah jalan.
6. **Email lama tidak dikabari saat email akun berganti.** Diputuskan: kirim `EmailBergantiMail`
   singkat ke alamat lama setelah perubahan berhasil (tanpa kode/tautan).
7. **Spam registrasi (email acak) bisa membakar kuota Gmail.** Dibatasi di §3.6 dengan kuota
   harian global, batas per jam per IP, dan "kirim hanya bila akun/kode aktif" untuk
   lupa-password dan kirim-ulang. **Captcha (Turnstile) di layar daftar** adalah solusi paling
   kuat dan dicatat sebagai perbaikan mendatang — tidak dikerjakan di skala skripsi.

## 10. Selesai bila

- Pelanggan baru daftar, menerima email berisi kode, dan baru bisa masuk setelah kode benar.
- Login berikutnya tidak lagi meminta kode, cukup email dan password.
- Pelanggan lupa password menyelesaikannya sendiri dari aplikasi tanpa menghubungi admin.
- Pelanggan berganti email, dan email baru baru aktif setelah kode benar.
- Kode salah, kedaluwarsa, terpakai, dan spam kirim semuanya ditolak dengan pesan Indonesia yang
  jelas dan tidak membocorkan data akun. Serangan register dengan email acak dibatasi kuota harian
  dan batas per IP; tidak ada akun sampah atau email keluar setelah batas tercapai.
- Admin masih bisa menolong pelanggan yang emailnya tidak bisa diakses.
- Test web dan mobile lulus, `EXCEPTION_FLOW_DAN_UI.md`, `SKRIP_DEMO.md`, `Autentikasi_Api.md`,
  `backend/konsep_api.md`, `status_implementasi.md`, dan `PRD_FITUR_TERTUNDA.md` diperbarui, dan
  tidak ada kredensial Gmail yang tertulis di repo.
- Test yang sudah ada disesuaikan: `AuthTest::test_pelanggan_dapat_mendaftar_dan_menerima_token`
  (register tidak lagi mengembalikan token) dan `ProfilTest::test_pelanggan_dapat_memperbarui_profil_tanpa_mengubah_password`
  (email berubah → `email_baru`, bukan `tb_user.email`), plus test Flutter login/lupa password.
