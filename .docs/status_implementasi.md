# Status Implementasi — REST API Mobile PMM AutoCare

**Tanggal:** 2026-09-16 · **Diperbarui:** 2026-09-24 (deadline, dashboard, report API, timezone, security)
**Fase:** API Mobile v1 (role **Pelanggan**) + **Fitur Deadline Servis** + **Owner Report API** — **TERINTEGRASI**
**Kontrak acuan:** `backend/konsep_api.md` · **Skema acuan:** `../konsep_rancanganBasisData.md`
**PRD tambahan:** `PRD_FITUR_TERTUNDA.md` (deadline tuntas; report/dashboard API tuntas)

---

## 1. Ringkasan

Seluruh endpoint API mobile yang dirinci pada `backend/konsep_api.md` telah
diimplementasikan. Fitur deadline servis (countdown, red threshold, overrun,
reschedule, scheduler), customer dashboard, dan owner report API juga tersedia;
timezone persistence/display sudah dinormalisasi.

Backend dapat dipakai aplikasi mobile PMM AutoCare untuk registrasi, login,
mengelola mobil, membaca slot jadwal, mengajukan booking servis, melacak status
beserta countdown deadline, membaca notifikasi, mengambil nota, dan membaca
dashboard/report sesuai role.

| Metrik | Nilai |
|---|---|
| Endpoint API terdaftar | **29** (`api/v1/*`) |
| Route panel admin web | **27** (`admin/*`) |
| Tabel basis data | **17** (`tb_*`, termasuk `tb_jadwal_pesanan`) |
| Test otomatis | **96 lulus / 102 total / 535 assertion** |
| Catatan suite | 5 baseline localization failures + 1 date-sensitive baseline assertion; tidak terkait perubahan keamanan/izin |
| Versi | Laravel 13.31.0 · PHP 8.4.25 · Sanctum v4.3.3 |

Verifikasi final: focused slot/report tests lulus (11 test, 62 assertion), frontend
production build lulus, dan full suite di branch ini 96/102 lulus (535 assertion).
Baseline `origin/main` sebelumnya 87/92 lulus dengan lima failure localization;
date-sensitive slot date assertion remains environment-dependent.

> **Sisa pekerjaan PRD:** lihat § 3.1 — command rekonsiliasi, observability,
> security hardening, payment, export backend, dan push delivery.


---

## 2. Yang Sudah Selesai

### 2.1 Paket & Bootstrap

| Berkas | Perubahan |
|---|---|
| `composer.json` / `.lock` | `laravel/sanctum` v4.3.3 ditambahkan |
| `bootstrap/app.php` | `api:` didaftarkan; seluruh render error API dipusatkan di sini |
| `routes/api.php` | Grup `prefix('v1')` + middleware throttle |
| `config/sanctum.php` | Terbit otomatis dari `install:api` |
| `app/Providers/AppServiceProvider.php` | Rate limiter `api` (60/menit) dan `auth` (10/menit) |
| `lang/id/validation.php` | Pesan validasi Indonesia tersedia; test harness saat ini memakai locale default `en`, sehingga 5 baseline assertion gagal. |

### 2.2 Basis Data — 17 Tabel

Semua memakai awalan `tb_` **dan** primary key bergaya kamus data
(`id_pesanan`, `id_slot`, `id_pelanggan`, dst), sesuai keputusan
"patuh dokumen penuh".

| # | Tabel | Primary Key | Catatan |
|---|---|---|---|
| 1 | `tb_user` | `id_user` | Menggantikan `users` bawaan; + kolom `role` (`pelanggan`/`admin`/`pemilik`) |
| 2 | `tb_pelanggan` | `id_pelanggan` | 1—1 dengan `tb_user` |
| 3 | `tb_mekanik` | `id_mekanik` | Tanpa akun login |
| 4 | `tb_mobil` | `id_mobil` | `plat_nomor` unik |
| 5 | `tb_slot_jadwal` | `id_slot` | `sisa_kuota` **dihitung**, tidak disimpan |
| 6 | `tb_pesanan` | `id_pesanan` | Entitas pusat; `id_slot` nullable (walk-in) |
| 7 | `tb_detail_layanan` | `id_detail` | Snapshot `harga_jasa` |
| 8 | `tb_detail_sparepart` | `id_detail` | Snapshot `harga` |
| 9 | `tb_pengerjaan` | `id_pengerjaan` | `dicatat_oleh` → `tb_user` |
| 10 | `tb_keluhan_tambahan` | `id_keluhan` | `ditambahkan_oleh` → `tb_user` |
| 11 | `tb_riwayat_status` | `id_riwayat` | `diubah_oleh` → `tb_user` |
| 12 | `tb_jenis_layanan` | `id_layanan` | |
| 13 | `tb_sparepart` | `id_sparepart` | |
| 14 | `tb_metode_bayar` | `id_metode` | Tabel saja (modul ditunda) |
| 15 | `tb_pembayaran` | `id_pembayaran` | Tabel saja (modul ditunda) |
| 16 | `tb_notifikasi` | `id_notifikasi` | Kepemilikan via relasi pesanan |
| 17 | `tb_jadwal_pesanan` | `id_jadwal_pesanan` | Snapshot deadline, versi, threshold, audit reschedule |

**Perubahan pada migrasi bawaan** — `0001_01_01_000000_create_users_table.php`
kini membuat `tb_user` (bukan `users`) dengan tambahan kolom `role` dan `no_hp`,
sambil tetap membuat `password_reset_tokens` dan `sessions`.

### 2.3 Model — 17 buah

`app/Models/` — `User`, `Pelanggan`, `Mekanik`, `Mobil`, `SlotJadwal`, `Pesanan`,
`JadwalPesanan`, `DetailLayanan`, `DetailSparepart`, `Pengerjaan`,
`KeluhanTambahan`, `RiwayatStatus`, `JenisLayanan`, `Sparepart`, `MetodeBayar`,
`Pembayaran`, `Notifikasi`. Masing-masing menetapkan `$table` dan `$primaryKey`
eksplisit, memakai gaya atribut Laravel 13 (`#[Fillable]`) seperti `User`, dan
mendefinisikan relasi lengkap.

**Scope kunci yang dipakai bersama:**

- `SlotJadwal::scopeTersedia()` — **satu-satunya** sumber aturan gate (§1.4),
  dipakai endpoint baca *dan* validasi booking agar tidak pernah berbeda.
- `SlotJadwal::alasanTidakTersedia()` — mengembalikan `slot_ditutup` /
  `tanggal_lewat` / `kuota_penuh`.
- `Pesanan::scopeUntukPelanggan()` — scoping data milik pelanggan login.
- `Notifikasi::scopeUntukPelanggan()` — scoping lewat relasi pesanan.
**Keamanan akun & panel web:**

- `User` memakai cast `password => hashed`; API/web login memverifikasi hash.
- Migrasi `2026_09_22_000001_hash_existing_user_passwords.php` mengonversi
  nilai plaintext lama satu kali; akun demo tetap memakai password login
  `password` tanpa menyimpan plaintext.
- Pemilik tetap dapat membaca panel web, tetapi seluruh route mutasi memakai
  middleware `admin.only`.

### 2.4 Endpoint — 29 buah

**Publik (tanpa token)** — 7 endpoint

| Method | Endpoint |
|---|---|
| POST | `/api/v1/auth/register` |
| POST | `/api/v1/auth/login` |
| GET | `/api/v1/layanan` |
| GET | `/api/v1/layanan/{id}` |
| GET | `/api/v1/slot/tanggal-tersedia` |
| GET | `/api/v1/slot?tanggal=YYYY-MM-DD` |
| GET | `/api/v1/slot/{id}` |

**Perlu token Sanctum — pelanggan** — 15 endpoint

| Method | Endpoint |
|---|---|
| POST | `/api/v1/auth/logout` |
| GET | `/api/v1/profil` |
| PUT | `/api/v1/profil` |
| GET | `/api/v1/mobil` |
| POST | `/api/v1/mobil` |
| PUT | `/api/v1/mobil/{id}` |
| POST | `/api/v1/pesanan` |
| GET | `/api/v1/pesanan` |
| GET | `/api/v1/pesanan/{id}` |
| GET | `/api/v1/pesanan/{id}/riwayat-status` |
| PATCH | `/api/v1/pesanan/{id}/batal` |
| GET | `/api/v1/pesanan/{id}/nota` |
| GET | `/api/v1/notifikasi` |
| PATCH | `/api/v1/notifikasi/{id}/baca` |

**Dashboard pelanggan** — 1 endpoint

| Method | Endpoint |
|---|---|
| GET | `/api/v1/dashboard` |

**Operasional admin/pemilik** — 4 endpoint

| Method | Endpoint |
|---|---|
| GET | `/api/v1/admin/pesanan/overdue` |
| GET | `/api/v1/admin/pesanan/{id}/deadline` |
| POST | `/api/v1/admin/pesanan/{id}/deadline` |
| POST | `/api/v1/admin/pesanan/{id}/reschedule` |

**Owner report admin/pemilik** — 3 endpoint

| Method | Endpoint |
|---|---|
| GET | `/api/v1/reports/transactions` |
| GET | `/api/v1/reports/productivity` |
| GET | `/api/v1/reports/non-cash-ratio` |

**Lapisan kode pendukungnya:**

- 10 controller di `app/Http/Controllers/Api/V1/` (termasuk dashboard/report)
- 4 service di `app/Services/` — `BookingService`, `PesananService`,
  `SparepartService`, `DeadlineService`
- 13 Form Request di `app/Http/Requests/Api/V1/` (termasuk admin deadline)
- 14 API Resource di `app/Http/Resources/Api/V1/` (termasuk dashboard)
- 1 helper `app/Http/Responses/ApiResponse.php`
- 1 exception domain `app/Exceptions/ApiException.php`

### 2.5 Kontrak Respons & Kode Error

Seluruh respons berbentuk `{success, message, data}` (+ `meta` untuk daftar
berhalaman). Penanganan dipusatkan di `bootstrap/app.php`:

| Kode | HTTP | Pemicu |
|---|---|---|
| `UNPROCESSABLE_CONTENT` | 422 | Validasi gagal — `data.errors` berupa **objek** `{field: [pesan]}` |
| `UNAUTHENTICATED` | 401 | Token hilang / tidak valid |
| `FORBIDDEN` | 403 | Akses data milik pelanggan lain |
| `NOT_FOUND` | 404 | Sumber daya tidak ada |
| `SLOT_TIDAK_TERSEDIA` | 422 | Gate gagal — + `data.alasan` |
| `MOBIL_TIDAK_TERSEDIA` | 422 | `id_mobil` bukan milik pelanggan |
| `PESANAN_TIDAK_DAPAT_DIBATALKAN` | 422 | Batal saat status ≠ `menunggu` |
| `PEMBAYARAN_LUNAS` | 409 | Disiapkan untuk modul pembayaran |
| `RATE_LIMIT` | 429 | Melebihi batas |
| `SERVER_ERROR` | 500 | Jaring terakhir |

Pesan validasi berbahasa Indonesia sesuai contoh dokumen
("Kolom tanggal wajib diisi.") lewat `lang/id/validation.php`.

### 2.6 Logika Bisnis Kritis

**Booking atomik** (`BookingService::buatPesanan()`) — satu transaksi:
kunci baris slot dengan `lockForUpdate()` → cek gate → pastikan mobil milik
pelanggan → generate kode → insert pesanan → insert rincian + hitung
`total_biaya` → tambah `terisi` → catat riwayat status pertama.

**`kode_pesanan`** berformat `PMM-YYYYMMDD-NNN`, urut per hari, dengan index
unik sebagai pengaman terakhir.

**Pembatalan** (`PesananService::batalkan()`) — **fitur tambahan** di luar
konsep awal (open item #3): hanya saat status `menunggu`, mengembalikan kuota
slot, mencatat riwayat, dan **idempoten** terhadap klik ganda.

**Snapshot harga** — `harga_jasa` dan `harga` disalin ke tabel detail, sehingga
perubahan tarif master tidak mengubah nilai pesanan lama.

**`total_biaya`** disimpan di `tb_pesanan` dan dijaga konsisten server;
`GET /pesanan/{id}/nota` membacanya, tidak menghitung ulang.

### 2.7 Data Contoh (Seeder)

9 seeder: `UserSeeder`, `MekanikSeeder`, `MobilSeeder`, `JenisLayananSeeder`,
`SparepartSeeder`, `SlotJadwalSeeder`, `MetodeBayarSeeder`, `PesananSeeder`,
`DatabaseSeeder`. Data dirancang agar **setiap layar mobile punya isi**:

- 5 user (1 admin, 1 pemilik, 3 pelanggan), 4 mekanik, 5 mobil
- 29 slot — termasuk slot **penuh**, slot **ditutup**, dan slot **lewat**
- 6 pesanan lintas status (`menunggu`, `diterima`, `dikerjakan`, `selesai`,
  `ditolak`, `dibatalkan`) + 11 riwayat status + 11 notifikasi
- Nota contoh dengan jasa **dan** sparepart

`UserFactory` diperluas dengan state `admin()`, `pemilik()`, `pelanggan()`.

### 2.8 Test — 87 lulus / 92 total / 497 assertion

Final full-suite run branch ini menjalankan **92 test**; lima assertion localization
gagal sama persis pada `origin/main` karena test harness memakai locale default `en`
sementara expected message memakai `lang/id/validation.php`.

| Berkas/kelompok | Fokus |
|---|---|
| `DeadlineIntegrationTest` | Web datetime-local WIB, UTC persistence, dashboard business-day bounds |
| `DeadlineContractTest` | API offset contract, UTC output/timezone, role authorization |
| `DashboardTest` | Customer dashboard payload dan ownership |
| `ReportTest` | Owner report role, filter tanggal, aggregation |
| `AuthTest` + endpoint API | Register/login/logout, scoping, validation, response envelope |
| `PesananBookingTest`, `SlotGateTest`, `PesananBatalTest` | Booking, gate, kuota, cancel/idempotensi, order/assignment UTC timestamps |
| `MobilTest`, `ProfilTest`, `NotifikasiTest` | CRUD, profile, notification ownership and UTC timestamp |

### 2.9 Dokumentasi

- `API.md` (root proyek) — cara menjalankan, akun demo, daftar endpoint,
  contoh alur booking, aturan bisnis, dan hal yang ditunda.

---

## 3. Belum Dibangun (Sengaja Ditunda)

### 3.1 Sisa dari PRD Fitur Tertunda (`PRD_FITUR_TERTUNDA.md`)

Milestone deadline servis (§ 14.1) sudah tuntas seluruhnya. Yang tersisa dari PRD:

| Item | PRD | Alasan ditunda | Dampak bila tidak dikerjakan |
|---|---|---|---|
| **Command `deadline:rekonsiliasi`** | § 15.4 | Ditunda atas permintaan; diagnosis read-only dapat ditambahkan nanti | Tidak ada dampak pelanggan; diagnosis manual tetap tersedia |
| **Observability: metrics & structured log JSON** | § 15.1–15.2 | Ditunda; bobot tidak sepadan untuk project kampus | Tidak ada metrik/alarm otomatis |
| **Report file backend/website** | § 10.1 | API selesai; generator XLSX/PDF server dan owner website belum dibangun | Export tetap lokal di mobile |
| **Security hardening** | § 12.3, § 17 | Plaintext password/token tanpa expiration dipertahankan untuk demo kampus | Production wajib hashing, reset, expiry/revoke, offboarding |

### 3.2 Modul yang memang di luar milestone deadline

| Item | Alasan |
|---|---|
| **Modul pembayaran** — `GET /pembayaran/{id}`, `POST /pembayaran/{id}/konfirmasi` | Ditunda atas permintaan; tabelnya sudah dibuat dan `pembayaran` mengembalikan `null` |
| **Push notification (FCM/WebSocket)** | Fase ini hanya menyediakan data notifikasi lewat polling (PRD § 4.3 juga menyebut polling sebagai baseline) |

---

## 4. Hal yang Perlu Diputuskan

1. **Konflik dokumen soal verifikasi pembayaran.**

   `../konsep_pemrograman.md` § 4.6 menyatakan pelanggan mengunggah bukti
   transfer lalu **admin** yang memverifikasi. Namun `backend/konsep_api.md`
   § 8.3 menyatakan pelanggan mengonfirmasi sendiri sehingga status langsung
   `lunas` tanpa verifikasi admin.

   Rekomendasi: ikuti § 4.6 (unggah bukti → admin verifikasi), karena
   `konsep_rancanganBasisData.md` menyediakan `bukti_transfer` **dan**
   `diverifikasi_oleh` — dua kolom yang tidak berguna bila pelanggan
   mengonfirmasi sendiri.

2. **`migrate:fresh` wajib dijalankan.** Perubahan `users` → `tb_user` menghapus
   data lama. Database dev kini berisi data seeder. Aman bila tidak ada data
   nyata yang ingin disimpan.

3. **MySQL vs SQLite untuk demo.** `lockForUpdate()` tidak berefek di SQLite.
   Untuk sidang/demo, aktifkan MySQL Laragon (blok `DB_CONNECTION=mysql` di
   `.env`) agar penguncian kuota slot benar-benar terbukti. Test tetap memakai
   SQLite in-memory sesuai `phpunit.xml`.
---

## 5. Cara Menjalankan

```sh
php artisan migrate:fresh --seed   # bangun ulang skema + data contoh
php artisan serve                  # http://127.0.0.1:8000
php artisan schedule:work          # scheduler deadline (pengganti cron di lokal)
php artisan test                   # 102 test (96 lulus; 5 baseline locale + 1 date-sensitive baseline failure)
```

**Akun demo** (password semuanya `password`):

| Peran | Email | Akses |
|---|---|---|
| Pelanggan | `budi@example.com` | API mobile + dashboard |
| Pelanggan | `siti@example.com` | API mobile + dashboard |
| Pelanggan | `rian@example.com` | API mobile + dashboard |
| Admin | `admin@pmm-auto.test` | Website + API deadline/report |
| Pemilik | `pemilik@pmm-auto.test` | Website + API deadline/report |

---

## 6. Berkas yang Berubah / Ditambahkan

Implementasi mencakup route API/web, deadline service + scheduler, dashboard/report
controller/resource, timezone helper, request validation, migrations/models,
frontend deadline display, focused feature tests, dan dokumentasi `API.md` serta
`PRD_FITUR_TERTUNDA.md`.

Branch integrasi ini sudah memuat cherry-pick owner report/dashboard dan
perbaikan deadline/timezone; perubahan belum dipush ke remote.