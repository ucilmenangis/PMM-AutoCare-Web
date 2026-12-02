# PRD Perbaikan Server Produksi

Ditulis 2 Desember 2026 dari hasil audit server `pmmautomotive.my.id` (hanya membaca, tidak ada yang
diubah). Web dan server: Alif. Mobile: tidak berubah. Urutan pengerjaan sesuai nomor.

## 1. Masalah utama: tombol aksi admin gagal "Koneksi Bermasalah"

### Gejala

Di panel admin, tombol yang memakai AJAX (Terima & Tugaskan, Mulai Kerjakan, Mobil Datang, Tidak
Datang, Cek Oke, hapus mekanik, dan lainnya) menampilkan "Koneksi Bermasalah: Gagal terhubung ke
server". Contoh 2 Des 20.40 WIB: PMM-20261203-001 tetap `menunggu`, dan log `pmm-web` tidak mencatat
`POST /admin/pesanan/1/terima` sama sekali. Request tidak pernah sampai ke server.

### Penyebab

Cloudflare Tunnel meneruskan request ke `php artisan serve` lewat http biasa dari `127.0.0.1`, dengan
header `X-Forwarded-Proto: https`. Laravel belum mempercayai proxy itu, jadi:

- `route()` menghasilkan `http://pmmautomotive.my.id/...`. Atribut `action` di form diubah Cloudflare
  ke https, tapi `data-url` tidak. Ada 36 atribut `data-*url="{{ route(...) }}"` di 12 view. Browser
  memblokir `fetch` ke http dari halaman https (mixed content), lalu JS masuk ke `catch`.
- `$request->ip()` selalu `127.0.0.1`. Semua batas per IP berlaku bersama untuk semua pengguna:
  `throttle:auth` 10 request per menit (`AppServiceProvider.php:84`), OTP 3 per jam per IP, dan jeda
  daftar 10 menit per IP (`config/app.php:120-121`). Satu orang daftar, orang lain harus menunggu.

Bukti di server (simulasi request tunnel):

```
http://pmmautomotive.my.id/admin/pesanan/22/kerjakan | ip=127.0.0.1
```

### Perbaikan

Di `bootstrap/app.php`, dalam `withMiddleware`:

```php
// Cloudflare Tunnel berjalan di server yang sama dan meneruskan X-Forwarded-*.
$middleware->trustProxies(at: ['127.0.0.1', '::1']);
```

Jangan mengganti view satu per satu dengan `route(..., false)`; satu baris di atas membereskan semua
`data-url` dan batas per IP sekaligus.

### Selesai bila

- Test baru: request dari `127.0.0.1` dengan `X-Forwarded-Proto: https` dan `X-Forwarded-For` menghasilkan
  `route()` berawalan `https://` dan `ip()` sama dengan IP di `X-Forwarded-For`; request dari IP lain
  yang mengirim header palsu tetap memakai IP aslinya.
- Di produksi, DevTools Console tidak lagi menampilkan "Mixed Content" saat menekan Terima & Tugaskan,
  dan pesanan berubah ke Diterima.
- Kolom `ip_address` di tabel `sessions` berisi IP pengunjung, bukan `127.0.0.1`.

## 2. Akun admin produksi memakai password `password`

Delapan akun di database produksi bisa masuk dengan `password`, termasuk satu-satunya admin
(`admin@pmm-auto.test`) dan pemilik (`pemilik@pmm-auto.test`). Repo GitHub publik dan seeder memuat
akun itu, jadi siapa pun bisa masuk panel admin.

Perbaikan: setelah seeding di produksi, ganti password admin dan pemilik dengan password kuat
(lewat tinker), dan simpan hanya di grup tim. Jangan jalankan seeder lengkap di produksi tanpa langkah
ini (`DEPLOY_SERVER.md` bagian 2).

## 3. Backup sebelum mengubah data produksi

Database produksi dikosongkan dan diisi ulang seeder pada 2 Des 20.30 WIB tanpa backup; backup
terakhir 28 Nov. Data uji coba hari itu hilang.

Perbaikan:

1. Cron backup harian, simpan 7 hari, salin juga ke luar VPS:
   ```
   30 18 * * * mysqldump PMM_AUTOCARE | gzip > /root/backup/PMM_AUTOCARE-$(date +\%F).sql.gz && find /root/backup -name 'PMM_AUTOCARE-*.sql.gz' -mtime +7 -delete
   ```
   (18.30 UTC = 01.30 WIB.)
2. Wajib `mysqldump` manual sebelum `migrate:fresh`, `db:seed`, atau migrasi yang mengubah kolom.

## 4. Cara deploy

- Hari ini ada perubahan langsung di server (`bootstrap/app.php`, 3 view, satu test, `.env`) yang belum
  di-commit lalu dibatalkan lagi pukul 19.46 WIB, sehingga bug di nomor 1 muncul kembali. Semua
  perubahan dikerjakan di laptop, di-commit, di-push, lalu di server cukup `git pull`.
- Jangan `systemctl stop pmm-web` selama build. Hari ini web mati 18.18 sampai 18.37 WIB dan
  pengunjung melihat halaman error Cloudflare. Pakai `php artisan down` dan `php artisan up`
  (`DEPLOY_SERVER.md` bagian 5).
- Set identitas git di server supaya commit tidak tercatat sebagai `root`:
  `git config user.name "Alif Taran Ihsan"` dan `git config user.email <email GitHub>`.

## 5. Keamanan server (VPS milik Alif)

| Temuan | Perbaikan |
|---|---|
| SSH root menerima password, 10.693 percobaan gagal dalam 24 jam, fail2ban mati | `PasswordAuthentication no`, `PermitRootLogin prohibit-password`, pasang fail2ban, ganti password root (pernah tertulis di chat) |
| Aplikasi masuk MariaDB sebagai `root` tanpa password | Buat user khusus dengan hak hanya ke `PMM_AUTOCARE` |
| `.env` dan `/root/workshop/.env.pmm.bak-202611221202` berizin 644 | `chmod 600` |
| `composer audit`: 5 celah di symfony/http-kernel, mailer, routing | `composer update symfony/http-kernel symfony/mailer symfony/routing`, jalankan test, commit `composer.lock` |
| 19 paket OS menunggu update, kernel menunggu reboot | Update dan reboot saat tidak ada demo |

## 6. Performa dan log

| Temuan | Perbaikan |
|---|---|
| `php artisan serve` satu worker; 6 request bersamaan diproses bergiliran (tiap request mundur sekitar 40 ms) | Tambah `Environment=PHP_CLI_SERVER_WORKERS=4` di unit `pmm-web`, lalu `systemctl daemon-reload` dan restart. Jangka panjang: nginx + php-fpm |
| `LOG_LEVEL=debug`, satu berkas log tanpa rotasi | `LOG_LEVEL=warning`, `LOG_STACK=daily` (`DEPLOY_SERVER.md` bagian 3) |
| Error bisnis biasa (`ApiException`: kode OTP salah, slot penuh) tercatat sebagai ERROR | Masukkan `ApiException` ke `dontReport` supaya error sungguhan terlihat |
| `storage/fonts/` (cache font dompdf) muncul sebagai berkas untracked | Tambahkan ke `.gitignore` |

## 7. Yang sudah sehat (tidak perlu disentuh)

- Cron `schedule:run` jalan tiap menit; tidak ada pesanan macet, job gagal, atau kuota slot yang tidak
  cocok.
- Kode server sama dengan `origin/main`, vendor cocok dengan `composer.lock`, semua migrasi sudah jalan.
- Validasi AJAX sudah 422 (`d9dbb71`) dan mekanik yang bertugas sudah dinonaktifkan di penugasan
  (`0280a0c`).
- Port 3030 dan 3306 tertutup dari luar, `.env` dan `.git` tidak bisa diunduh, sertifikat HTTPS berlaku
  sampai 1 Feb 2027.
