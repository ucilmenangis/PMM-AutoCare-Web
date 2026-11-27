# Pasang di Server

## 0. Server yang dipakai (22 November 2026)

- Domain: `https://pmmautomotive.my.id` (Cloudflare Tunnel, service `cloudflared-pmmauto`, config
  `/etc/cloudflared/config-pmmauto.yml`).
- VPS dari Alif, dipakai bersama project lain (pterodactyl, bot): **hanya sentuh**
  `/root/workshop/PMM-AutoCare-Web`. Akses lewat SSH key (alias `pmm-semester` di laptop ucil), bukan password.
- Web berjalan dengan `php artisan serve --host=0.0.0.0 --port=3030`; port 3030 tidak terbuka ke internet.
- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://pmmautomotive.my.id` (diperbaiki 22 Nov;
  cadangan `.env` lama di `/root/workshop/.env.pmm.bak-*`).
- Cron PMM dipasang 22 Nov (`* * * * * cd /root/workshop/PMM-AutoCare-Web && php artisan schedule:run`); terbukti
  jalan di syslog. Sebelumnya tidak ada, jadi pesanan hangus, tolak otomatis, dan denda inap tidak jalan.
- Jangan membuat commit langsung di server. Kerjakan di laptop, push, lalu di server `git pull`.
- Belum: ganti `artisan serve` ke nginx + php-fpm (cukup untuk demo).

Ditulis 30 Oktober 2026, bagian di bawah dicek ke kode. Isinya dicek ke kode: `composer.json`, `config/app.php`, `routes/console.php`, dan `.env.example`.

## 1. Kebutuhan server

| Kebutuhan | Nilai | Sumber |
|---|---|---|
| PHP | 8.3 ke atas, ekstensi standar Laravel (pdo_mysql, mbstring, openssl, intl, bcmath) | `composer.json` (`"php": "^8.3"`), Laravel 13 |
| Database | MySQL 8 atau MariaDB 10.11 | `.env` lokal memakai MySQL; `lockForUpdate()` butuh database dengan kunci baris (bukan SQLite) |
| Node | 20 ke atas, hanya untuk build aset (Vite 8) | `package.json` |
| Cron | Wajib, tiap menit | `routes/console.php` |
| HTTPS | Sangat disarankan; aplikasi mobile mengirim token login | |
| Queue worker | Tidak perlu, tidak ada job antrean | |
| `storage:link` | Tidak perlu, tidak ada unggahan file | |

Pilihan hosting yang memenuhi syarat di atas: VPS (paling bebas), atau shared hosting yang menyediakan PHP 8.3, akses SSH, dan cron per menit. Shared hosting tanpa cron per menit **tidak cocok**, karena empat aturan bisnis bergantung pada scheduler (lihat bagian 4).

## 2. Pemasangan pertama

```bash
git clone https://github.com/ucilmenangis/PMM-AutoCare-Web.git pmmauto-web
cd pmmauto-web
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
# isi .env (bagian 3), buat database kosong, lalu:
php artisan migrate --force
php artisan db:seed --class=JenisLayananSeeder --force
php artisan db:seed --class=MetodeBayarSeeder --force
npm ci && npm run build      # public/build tidak ikut git
php artisan optimize
php artisan slot:buat-otomatis
```

Jangan jalankan `php artisan db:seed` tanpa `--class` di server sungguhan: seeder lengkap mengisi akun demo berpassword `password` dan pesanan contoh.

Akun admin dan pemilik pertama dibuat manual (ganti email, nama, nomor HP, dan password):

```bash
php artisan tinker --execute 'App\Models\User::create(["name"=>"Admin PMM","email"=>"admin@pmmauto.id","role"=>App\Models\User::ROLE_ADMIN,"no_hp"=>"081200000001","password"=>"GANTI_PASSWORD_KUAT","email_verified_at"=>now()]);'
```

Untuk pemilik, ganti `ROLE_ADMIN` menjadi `ROLE_PEMILIK`. Mekanik dan sparepart diisi lewat panel admin.

## 3. Isi `.env` di server

| Kunci | Nilai server | Catatan |
|---|---|---|
| `APP_ENV` | `production` | |
| `APP_DEBUG` | `false` | `true` membocorkan isi error ke pengguna |
| `APP_URL` | `https://domain-pmm` | |
| `DB_CONNECTION`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `mysql` dan data database server | |
| `BUSINESS_TIMEZONE` | `Asia/Jakarta` | Waktu tetap disimpan UTC |
| `BENGKEL_JAM_BUKA`, `BENGKEL_JAM_TUTUP` | `08:30:00`, `17:30:00` | Jam resmi PMM |
| `TEMPLATE_JADWAL_HARIAN`, `TEMPLATE_DURASI_MENIT` | `5`, `120` | Slot harian otomatis |
| `TOLERANSI_TELAT_MENIT` | `15` | Batas sebelum Tidak Datang atau Walk-in |
| `PERSETUJUAN_PENGINGAT_MENIT` | `60` | Pengingat persetujuan tambahan (tambahan tidak punya batas jawab sejak 27 Nov) |
| `LOG_LEVEL` | `warning` | |

## 4. Cron (wajib)

```
* * * * * cd /path/pmmauto-web && php artisan schedule:run >> /dev/null 2>&1
```

Tanpa cron ini:

| Command | Jadwal | Akibat bila mati |
|---|---|---|
| `slot:buat-otomatis` | 00:00 WIB | Tidak ada slot baru, pelanggan tidak bisa booking |
| `pesanan:kedaluwarsa` | tiap 15 menit | Pesanan `menunggu` yang slotnya lewat tidak ditolak |
| `sparepart:kedaluwarsa` | tiap 5 menit | Persetujuan sparepart tidak pernah diingatkan atau ditolak otomatis |
| `deadline:pantau` | tiap menit | Peringatan dan overdue deadline tidak muncul |

Cek setelah pasang: `php artisan schedule:list`.

## 5. Pembaruan kode

```bash
cd /path/pmmauto-web
php artisan down
# backup database dulu, misalnya: mysqldump -u USER -p DB > backup-$(date +%F).sql
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan optimize
php artisan up
```

Jangan pernah `migrate:fresh` di database yang berisi data. Semua migration sampai 30 Oktober 2026 bersifat additive (hanya menambah kolom atau tabel).

## 6. Aplikasi mobile untuk server

```bash
cd pmmauto_mobile
flutter build apk --release --dart-define=API_BASE_URL=https://domain-pmm
```

Isi alamat dasar saja, tanpa `/api/v1`; aplikasi menambahkannya sendiri (`lib/common/api_client.dart`).

| Hal | Keadaan per 30 Oktober 2026 |
|---|---|
| Izin internet di APK rilis | Sudah ada di `android/app/src/main/AndroidManifest.xml` |
| Tanda tangan APK | Masih memakai kunci debug (`signingConfigs.debug`). Cukup untuk dibagikan ke penguji, tidak bisa untuk Play Store |
| `applicationId` | Masih `com.example.pmmauto_mobile`. Harus diganti sebelum Play Store, dan setelah diganti tidak bisa diubah lagi |
| Nama aplikasi | "PMM AutoCare" di Pengaturan (`application`), "PMM Auto" di bawah ikon (`MainActivity`) agar tidak terpotong, sejak 2 November 2026 |
| Versi | `1.0.0+1` di `pubspec.yaml` |

## 7. Cek setelah pasang

1. Buka `https://domain-pmm/login`, masuk sebagai admin.
2. `php artisan schedule:list` menampilkan keempat command.
3. Halaman Kelola Jadwal Booking menampilkan slot hari ini.
4. Daftar akun pelanggan baru dari APK, lalu booking satu slot; pesanan muncul di panel.
