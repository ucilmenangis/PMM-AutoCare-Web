# REST API PMM AutoCare (`/api/v1`)

Dokumen ini merangkum API yang dipakai aplikasi **mobile**. Aplikasi hanya untuk
**pelanggan**; admin dan pemilik bekerja di panel web.

Kontrak lengkap tiap endpoint ada di `.docs/backend/konsep_api.md`.
Skema basis data ada di `.docs/konsep_rancanganBasisData.md`.

---

## Menjalankan

```sh
# Existing database: backup first, then apply pending migrations.
php artisan migrate
```

On a fresh/demo database only, use the destructive rebuild:

```sh
php artisan migrate:fresh --seed
```

```sh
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
| `BOOKING_DIBLOKIR` | 422 (+ `data.diblokir_sampai`) |
| `STATUS_TIDAK_SESUAI` | 422 (+ `data.status_saat_ini`) |
| `GARANSI_TIDAK_BERLAKU` | 422 (+ `data.garansi_sampai`) |
| `PEMBAYARAN_LUNAS` | 409 |
| `RATE_LIMIT` | 429 |

Autentikasi memakai Bearer token Sanctum:
`Authorization: Bearer <token>`.
Password baru/perubahan password minimal 8 dan maksimal 72 byte UTF-8; semua
write path menyimpan hash. Login menerima hash bcrypt, Argon2id, dan Argon2i,
tanpa fallback login plaintext.
---

## Akun demo (hasil seeder)

| Peran | Email | Password | Akses |
|---|---|---|---|
| Pelanggan | `budi.santoso@gmail.com` | `password` | API mobile |
| Pelanggan | `siti.aminah@gmail.com` | `password` | API mobile |
| Pelanggan | `rian.pratama@gmail.com` | `password` | API mobile |
| Pelanggan | `agus.setiawan@gmail.com` | `password` | API mobile |
| Admin | `rahmat.hidayat@pmm-automotive.com` | `password` | Panel web saja |
| Pemilik | `sutrisno.hadi@pmm-automotive.com` | `password` | Panel web saja (laporan dan dashboard) |

Aplikasi mobile hanya untuk pelanggan. Token pelanggan berlaku 30 hari.

---

## Endpoint

### Publik (tanpa token)

| Method | Endpoint | Keterangan |
|---|---|---|
| POST | `/api/v1/auth/register` | Daftar akun + profil pelanggan, langsung dapat token |
| POST | `/api/v1/auth/login` | Login pelanggan; akun admin dan pemilik ditolak `403` "Akun ini hanya untuk panel web." |
| GET | `/api/v1/aturan` | Batas pembatalan, batas ambil, denda harian, dan masa garansi |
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
| DELETE | `/api/v1/mobil/{id}` | Hapus mobil yang belum pernah dipesan |
| POST | `/api/v1/pesanan` | **Booking servis** (endpoint pusat) |
| GET | `/api/v1/pesanan` | Riwayat pesanan (`?status=&page=&per_page=`, `status` boleh beberapa dipisah koma) |
| GET | `/api/v1/pesanan/{id}` | Detail pesanan |
| GET | `/api/v1/pesanan/{id}/riwayat-status` | Pelacakan status |
| PATCH | `/api/v1/pesanan/{id}/batal` | Batalkan saat menunggu atau diterima, kapan saja sebelum mobil datang (idempoten) |
| POST | `/api/v1/pesanan/{id}/cek-oke` | Mobil sudah oke, pesanan selesai |
| POST | `/api/v1/pesanan/{id}/cek-bermasalah` | Servis ulang, body `alasan` 10–255 karakter |
| POST | `/api/v1/pesanan/{id}/berhenti` | Selesai dengan Catatan setelah servis ulang, body `alasan` 10–255 karakter |
| POST | `/api/v1/pesanan/{id}/garansi` | Ajukan garansi dengan `keluhan` dan `id_slot` |
| GET | `/api/v1/pesanan/{id}/nota` | Nota digital (jasa + sparepart disetujui + status pembayaran) |
| POST | `/api/v1/pesanan/{id}/sparepart/{id_detail}/setujui` | Setujui sparepart tambahan |
| POST | `/api/v1/pesanan/{id}/sparepart/{id_detail}/tolak` | Tolak sparepart tambahan |
| POST | `/api/v1/pesanan/{id}/layanan/{id_detail}/setujui` | Setujui jasa tambahan |
| POST | `/api/v1/pesanan/{id}/layanan/{id_detail}/tolak` | Tolak jasa tambahan |
| GET | `/api/v1/notifikasi` | Notifikasi (`?belum_baca=1`) |
| PATCH | `/api/v1/notifikasi/{id}/baca` | Tandai dibaca (idempoten) |

Detail pesanan menyertakan `datang_at` dan `tidak_datang_at` dalam UTC. Pesanan yang mobilnya sudah datang dibalas `PESANAN_TIDAK_DAPAT_DIBATALKAN`.
Profil mengirim `tidak_datang_30_hari`, `diblokir_sampai`, `jumlah_pesanan`, dan `jumlah_selesai`.
Detail pesanan menyertakan `siap_dicek_at`, `servis_ulang`, `tes_akhir`, `selesai_dengan_catatan`, `catatan_selesai`, dan `dapat_berhenti`. Item jasa/sparepart menyertakan `ditanggung_bengkel`, `alasan_ditanggung`, dan `kerusakan_lain`.
Detail mengirim `batas_ambil_at`, `hari_inap`, dan `denda_inap`; nota mengirim `hari_inap` dan `denda_inap`.
Ringkasan pesanan mengirim `id_pesanan_asal` dan `mobil` (`merk`, `tipe`, `plat_nomor`). Detail mengirim `pesanan_asal`, `garansi_sampai`, `dapat_ajukan_garansi`, dan `alasan_garansi` (kalimat satu baris kenapa garansi belum bisa diajukan, `null` bila bisa atau belum lunas); nota mengirim `pesanan_asal`.
Jasa di pesanan garansi dicatat Rp 0 dan langsung disetujui; setelah Bukan Garansi, jasa menunggu persetujuan dengan harga normal.
Garansi baru mulai setelah pembayaran lunas: `garansi_sampai` = `waktu_bayar` + `garansi_hari`, `null` bila belum lunas. Garansi yang hangus atau dibatalkan tidak mengunci pesanan asal; pelanggan yang diblokir tetap boleh mengajukan garansi.
Detail, ringkasan, dan nota mengirim `bukan_garansi` dan `alasan_bukan_garansi`. Penandaan Bukan Garansi hanya dari panel web admin; jasa dihitung ulang ke harga master dan kembali menunggu persetujuan pelanggan.
Pesanan garansi yang selesai dengan total Rp 0 otomatis lunas memakai metode `Garansi` (tidak bisa dipilih manual).

Semua field datetime yang merepresentasikan instant (`waktu`, `waktu_kirim`,
`waktu_pesan`, `status_terakhir_diubah`, `waktu_mulai`, `waktu_selesai`) memakai
ISO-8601 UTC berakhiran `Z` pada response API, termasuk status history,
notifikasi, order list/detail, dan penugasan. Field date-only/time-only slot
(`tanggal`, `jam_mulai`, `jam_selesai`) tetap memakai format bisnisnya.
Dashboard juga mengembalikan `data.timezone` (`Asia/Jakarta`) sebagai timezone
bisnis; client tidak boleh menebak timezone dari string timestamp.

Admin dan pemilik tidak memakai API. Deadline, reschedule, daftar terlambat,
dan laporan ada di panel web (`/admin/pesanan`, `/admin/laporan`). Endpoint
`/api/v1/admin/*` dan `/api/v1/reports/*` dihapus 14 November 2026.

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
- **Panel slot & RBAC:** pembuatan slot menolak tanggal lampau WIB dan gabungan
  `tanggal + jam_mulai` yang sudah `<=` waktu bisnis. Form memakai tanggal WIB
  untuk nilai default dan `min`. Slot yang sudah elapsed tidak dapat diedit atau
  dipindahkan ke waktu lebih akhir. Pemilik boleh membaca panel; hanya admin
  boleh melakukan mutasi web.
- **AJAX form:** error HTTP non-2xx masuk jalur error, menampilkan pesan
  validasi/API, dan mempertahankan isi form/modal. Callback sukses hanya berjalan
  pada respons 2xx.

---

## Hal yang belum dibangun (fase berikutnya)

- **Pembayaran oleh pelanggan** — tidak ada. Diputuskan 2026-10-29: admin
  mencatat pembayaran lunas di panel web (`POST /admin/pesanan/{id}/pembayaran`)
  setelah pesanan selesai, pelanggan melihat statusnya di field `pembayaran`
  pada nota dan detail pesanan. Tidak ada unggah bukti transfer dan tidak ada
  payment gateway.
- **Operasional admin** — approve/tolak, penugasan mekanik, progres, sparepart,
  catat pembayaran, dan reschedule deadline tersedia pada panel website;
  API v1 hanya mengekspos endpoint deadline dan laporan yang didokumentasikan di
  atas.
- **Push notification** — saat ini notifikasi hanya dibaca lewat polling
  `GET /notifikasi`.

---

## Catatan teknis
- **Password migration:** setelah backup, deploy dengan `php artisan migrate`;
  migration `2026_09_22_000001_hash_existing_user_passwords.php` idempoten.
  Plaintext legacy di atas 72 byte memakai Argon2id (fallback Argon2i), tanpa
  jalur downgrade aman. Hash bcrypt lama yang sudah terpotong pada input di atas
  72 byte tidak dapat memulihkan suffix yang dibuang. Plaintext yang kebetulan
  tampak seperti hash yang dikenali bersifat ambigu dan dipertahankan oleh
  migration; kasus ini tidak dianggap terselesaikan.
- **Locale:** default aplikasi, `.env` contoh, dan test memakai `id`; tidak ada
  lagi failure locale atau assertion date-dependent pada full suite saat ini.

- **MySQL vs SQLite.** `lockForUpdate()` tidak berefek di SQLite. Untuk demo
  atau sidang, aktifkan MySQL Laragon (blok `DB_CONNECTION=mysql` di `.env`)
  agar penguncian kuota slot benar-benar bekerja. Test tetap memakai SQLite
  in-memory (`phpunit.xml`).
- **Rate limit.** 60 permintaan/menit per pengguna (`throttle:api`);
  endpoint auth dibatasi 10/menit per IP (`throttle:auth`).
- **Pesan validasi** berbahasa Indonesia (`lang/id/validation.php`, `APP_LOCALE=id`).
