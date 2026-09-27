# REST API PMM AutoCare (`/api/v1`)

Dokumen ini merangkum API yang dipakai aplikasi **mobile** (role **pelanggan**) dan
halaman laporan pemilik (role **pemilik**; admin juga diizinkan untuk laporan).

Kontrak lengkap tiap endpoint ada di `.docs/backend/konsep_api.md`.
Skema basis data ada di `.docs/konsep_rancanganBasisData.md`.

---

## Menjalankan

```sh
php artisan migrate:fresh --seed   # bangun ulang skema + data contoh
php artisan serve                  # http://127.0.0.1:8000
php artisan test                   # seluruh suite
```

Semua respons JSON memakai pembungkus seragam:

```json
{ "success": true, "message": "...", "data": { } }
```

Daftar berhalaman menambahkan `meta: {total, per_page, current_page, last_page}`.
Error menyertakan kode stabil pada `data.kode`:

| Kode | HTTP |
|---|---|
| `UNPROCESSABLE_CONTENT` | 422 (validasi; `data.errors` berupa objek `{field: [pesan]}`) |
| `UNAUTHENTICATED` | 401 |
| `FORBIDDEN` | 403 (data milik pelanggan lain) |
| `NOT_FOUND` | 404 |
| `SLOT_TIDAK_TERSEDIA` | 422 (+ `data.alasan`: `slot_ditutup` \| `tanggal_lewat` \| `kuota_penuh`) |
| `MOBIL_TIDAK_TERSEDIA` | 422 |
| `PESANAN_TIDAK_DAPAT_DIBATALKAN` | 422 |
| `PEMBAYARAN_LUNAS` | 409 |
| `RATE_LIMIT` | 429 |

Autentikasi memakai Bearer token Sanctum:
`Authorization: Bearer <token>`.

---

## Akun demo (hasil seeder)

| Peran | Email | Password | Akses |
|---|---|---|---|
| Pelanggan | `budi@example.com` | `password` | API mobile |
| Pelanggan | `siti@example.com` | `password` | API mobile |
| Pelanggan | `rian@example.com` | `password` | API mobile |
| Admin | `admin@pmm-auto.test` | `password` | Website + API operasional/report |
| Pemilik | `pemilik@pmm-auto.test` | `password` | Website + API operasional/report |

Akun `admin` dan `pemilik` menerima token dari `auth/login` untuk endpoint
operasional deadline dan laporan. Endpoint API mobile tetap role pelanggan.

---

## Endpoint

### Publik (tanpa token)

| Method | Endpoint | Keterangan |
|---|---|---|
| POST | `/api/v1/auth/register` | Daftar akun + profil pelanggan, langsung dapat token |
| POST | `/api/v1/auth/login` | Login pelanggan, admin, atau pemilik sesuai role |
| GET | `/api/v1/layanan` | Daftar layanan & tarif |
| GET | `/api/v1/layanan/{id}` | Detail satu layanan |
| GET | `/api/v1/slot/tanggal-tersedia` | Tanggal yang masih punya slot (opsional `?dari=&sampai=`) |
| GET | `/api/v1/slot?tanggal=YYYY-MM-DD` | Slot tersedia pada tanggal tertentu |
| GET | `/api/v1/slot/{id}` | Detail slot (hanya bila lolos gate) |

### Perlu token

| Method | Endpoint | Keterangan |
|---|---|---|
| POST | `/api/v1/auth/logout` | Cabut token aktif |
| GET | `/api/v1/dashboard` | Ringkasan (token pelanggan): nama, jumlah mobil, servis aktif terbaru, dan tiga pesanan selesai terakhir |
| GET | `/api/v1/profil` | Profil + `jumlah_mobil` |
| PUT | `/api/v1/profil` | Ubah profil (`password` opsional) |
| GET | `/api/v1/mobil` | Daftar mobil milik sendiri |
| POST | `/api/v1/mobil` | Tambah mobil |
| PUT | `/api/v1/mobil/{id}` | Ubah mobil |
| POST | `/api/v1/pesanan` | **Booking servis** (endpoint pusat) |
| GET | `/api/v1/pesanan` | Riwayat pesanan (`?status=&page=&per_page=`) |
| GET | `/api/v1/pesanan/{id}` | Detail pesanan |
| GET | `/api/v1/pesanan/{id}/riwayat-status` | Pelacakan status |
| PATCH | `/api/v1/pesanan/{id}/batal` | Batalkan (hanya saat `menunggu`, idempoten) |
| GET | `/api/v1/pesanan/{id}/nota` | Nota digital (jasa + sparepart) |
| GET | `/api/v1/notifikasi` | Notifikasi (`?belum_baca=1`) |
| PATCH | `/api/v1/notifikasi/{id}/baca` | Tandai dibaca (idempoten) |

Semua field datetime yang merepresentasikan instant (`waktu`, `waktu_kirim`,
`waktu_pesan`, `status_terakhir_diubah`, `waktu_mulai`, `waktu_selesai`) memakai
ISO-8601 UTC berakhiran `Z` pada response API, termasuk status history,
notifikasi, order list/detail, dan penugasan. Field date-only/time-only slot
(`tanggal`, `jam_mulai`, `jam_selesai`) tetap memakai format bisnisnya.
Dashboard juga mengembalikan `data.timezone` (`Asia/Jakarta`) sebagai timezone
bisnis; client tidak boleh menebak timezone dari string timestamp.

### Deadline operasional (token admin/pemilik)

| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/v1/admin/pesanan/overdue` | Pesanan aktif dengan deadline terlewat |
| GET | `/api/v1/admin/pesanan/{id}/deadline` | Deadline aktif + riwayat versi |
| POST | `/api/v1/admin/pesanan/{id}/deadline` | Tetapkan deadline pertama |
| POST | `/api/v1/admin/pesanan/{id}/reschedule` | Jadwalkan ulang dengan versi + alasan |

`target_selesai_at` pada endpoint deadline wajib ISO-8601 dengan offset eksplisit
(contoh `2026-09-28T10:00:00+07:00`) atau akhiran `Z`. Server menyimpan UTC dan
mengembalikan timestamp UTC berakhiran `Z` serta `timezone: Asia/Jakarta`.

### Laporan pemilik (token admin/pemilik)

| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/v1/reports/transactions?start=&end=` | Rekap pesanan, nominal, status, dan deret harian |
| GET | `/api/v1/reports/productivity?start=&end=` | Rekap pekerjaan yang memiliki `waktu_mulai` |
| GET | `/api/v1/reports/non-cash-ratio?start=&end=` | Rekap pembayaran lunas dan proporsi non-tunai |

`start` dan `end` opsional, format `YYYY-MM-DD`, dan bersifat inklusif.
Tanpa `start`, periode dimulai dari awal bulan berjalan; tanpa `end`, periode
berakhir pada hari berjalan. Tanggal ditafsirkan pada `BUSINESS_TIMEZONE`
(default `Asia/Jakarta`). Server menolak tanggal efektif di masa depan dan
rentang lebih dari 366 hari (batas inklusif). Semua respons memakai envelope
standar dengan payload `data.period`, `data.summary`, dan `data.daily`.

---

## Contoh alur booking

```sh
# 1. Login
TOKEN=$(curl -s -X POST http://127.0.0.1:8000/api/v1/auth/login \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"email":"budi@example.com","password":"password"}' | jq -r .data.token)

# 2. Lihat slot tersedia
curl -s "http://127.0.0.1:8000/api/v1/slot?tanggal=2026-09-20" -H "Accept: application/json"

# 3. Ajukan pesanan
curl -s -X POST http://127.0.0.1:8000/api/v1/pesanan \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"id_mobil":1,"id_slot":21,"keluhan":"Mesin bergetar saat idling",
       "detail_layanan":[{"id_layanan":1,"jumlah":1},{"id_layanan":2,"jumlah":1}]}'
```

---

## Aturan bisnis penting

- **Gate slot** — slot tersedia hanya bila `status = 'dibuka'`, gabungan
  `tanggal + jam_mulai` lebih besar dari waktu bisnis `BUSINESS_TIMEZONE`, dan
  `terisi < kapasitas`. Aturan ini ditulis pada `SlotJadwal::scopeTersedia()` dan
  dipakai bersama endpoint baca serta validasi booking.
- **Kuota slot** — `terisi` ditambah saat booking dan dikembalikan saat
  pembatalan, keduanya di dalam transaksi dengan `lockForUpdate()`.
- **`kode_pesanan`** berformat `PMM-YYYYMMDD-NNN`, urut per hari.
- **`total_biaya`** disimpan di `tb_pesanan` dan dijaga konsisten server;
  nota membacanya, tidak menghitung ulang.
- **Tarif & harga disimpan sebagai snapshot** di `tb_detail_layanan` /
  `tb_detail_sparepart`, agar perubahan tarif master tidak mengubah pesanan lama.
- **Scoping pelanggan** — pelanggan tidak pernah bisa melihat atau mengubah data
  pelanggan lain; percobaan menghasilkan **403**, bukan 404.

---

## Hal yang belum dibangun (fase berikutnya)

- **Modul pembayaran** — `GET /pembayaran/{id}` dan `POST /pembayaran/{id}/konfirmasi`
  belum ada. Tabel `tb_pembayaran` dan `tb_metode_bayar` sudah dibuat, dan
  `PesananDetailResource` mengembalikan `pembayaran: null` sementara.

  > Ada konflik antar dokumen yang perlu diputuskan lebih dulu:
  > `konsep_pemrograman.md` § 4.6 menyatakan **admin** yang memverifikasi
  > pembayaran, sedangkan `konsep_api.md` § 8.3 menyatakan pelanggan
  > mengonfirmasi sendiri sehingga langsung `lunas`.

- **Operasional admin** — approve/tolak, penugasan mekanik, progres, sparepart,
  verifikasi pembayaran, dan reschedule deadline tersedia pada panel website;
  API v1 hanya mengekspos endpoint deadline dan laporan yang didokumentasikan di
  atas.
- **Push notification** — saat ini notifikasi hanya dibaca lewat polling
  `GET /notifikasi`.

---

## Catatan teknis

- **MySQL vs SQLite.** `lockForUpdate()` tidak berefek di SQLite. Untuk demo
  atau sidang, aktifkan MySQL Laragon (blok `DB_CONNECTION=mysql` di `.env`)
  agar penguncian kuota slot benar-benar bekerja. Test tetap memakai SQLite
  in-memory (`phpunit.xml`).
- **Rate limit.** 60 permintaan/menit per pengguna (`throttle:api`);
  endpoint auth dibatasi 10/menit per IP (`throttle:auth`).
- **Pesan validasi** berbahasa Indonesia (`lang/id/validation.php`, `APP_LOCALE=id`).
