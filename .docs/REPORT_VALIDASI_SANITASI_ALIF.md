# Report Validasi & Sanitasi Input Server-Side

**Dikerjakan oleh:** Alif Taran Ihsan
**Tanggal:** 2026-10-05
**Status:** ✅ SELESAI — 355 test lulus / 355 total / 1.408 assertion
**Cakupan:** 12 FormRequest panel admin + 13 FormRequest API mobile + query URL controller admin

Laporan ini hasil cross-check seluruh input request terhadap backend: apakah
input berisi simbol, apakah setiap request disanitasi, dan apakah alur
validasinya sesuai konsep data modul masing-masing.

---

## 1. Prinsip yang dipakai

1. **Simbol ditolak dengan alert error, bukan dibersihkan diam-diam.** Input
   yang mengandung `<> # $ % @ { }` dll. gagal validasi (422 / pesan error) dan
   pengguna melihat alasannya dalam bahasa Indonesia.
2. **Satu sumber aturan simbol:** whitelist `ValidasiNama::POLA`
   (`app/Support/ValidasiNama.php`) — huruf, angka, spasi, dan tanda baca wajar
   (titik, koma, strip, garis miring, tanda kurung, &, petik, °). Dipakai
   master data *dan* teks bebas.
3. **Sanitasi ringan di `prepareForValidation()`:** trim + rapikan spasi ganda
   (`ValidasiNama::rapikan()`), normalisasi no HP (buang spasi/strip) dan plat
   nomor (huruf besar, satu spasi). Tidak pernah membuang simbol.
4. Yang sudah kuat sebelumnya TIDAK diduplikasi: gate slot & kepemilikan mobil
   tetap di `BookingService` (transaksi berkunci), cek stok tetap di
   `SparepartService`, auth tetap di middleware route.

---

## 2. Checklist sanitasi yang selesai dikerjakan

### A. Panel Admin — teks bebas

- [x] `StorePesananRequest.keluhan` (+ `UpdatePesananRequest` lewat `aturanRincian()`):
      tambah `min:10`, `regex:POLA` (simbol ditolak), trim + rapikan spasi —
      spasi-only tidak lolos cek minimal.
- [x] `StorePesananRequest.detail_layanan`: plafon `max:20` baris (tiap baris
      memicu query `exists` — tanpa plafon membuka beban CPU berlebih).
- [x] `StorePesananRequest.id_pelanggan / id_mobil / id_slot / detail_layanan.*.id_layanan`:
      tambah `min:1` (fail-cepat; `exists` tetap penjaga utama).
- [x] `TolakPesananRequest.keterangan`: `prepareForValidation` trim (`"     "`
      tidak lolos `min:5`), `regex:POLA`, pesan `.max` dan `.regex` dilengkapi.
- [x] `RescheduleDeadlineRequest.alasan` (web): tambah `min:10` (disamakan API),
      `regex:POLA`, trim; `red_threshold_minutes` `min:0` → `min:1`
      (disamakan `TerimaPesananRequest` — ambang 0 tidak bermakna).
- [x] `CatatSparepartRequest.jumlah`: pesan `.max` yang hilang dilengkapi.
      Cek stok tetap di `SparepartService` (tidak diduplikasi).

### B. Panel Admin — query URL (sebelumnya tanpa validasi)

- [x] **BUG 500 diperbaiki** `SlotController@index`: `dari`/`sampai` dari URL
      dulu divalidasi berformat `Y-m-d` (`tanggalValid()` — regex + `Carbon::hasFormat`)
      sebelum dipakai; nilai sampah diabaikan → tabel kembali ke rentang default, bukan 500.
- [x] `SlotController@index`: `preset` di luar daftar dan `status` asing diabaikan
      aman (filter mati) — tidak pernah masuk query.
- [x] `PesananController@index`: `status` wajib salah satu dari 6 status sah
      (konstanta `Pesanan`), nilai asing → 422 pesan Indonesia; `q` dipangkas maks
      100 karakter (cegah LIKE raksasa).

### C. API Mobile

- [x] `Api/V1/StorePesananRequest`: `id_mobil` + `exists` (kepemilikan tetap di
      `BookingService`); `keluhan` + `min:10`, `regex:POLA`, trim baru;
      `detail_layanan` + `max:20`; `id_*` + `min:1`; perbarui `Rule::exists`
      layanan aktif; pesan Indonesia dilengkapi.
- [x] `Api/V1/LoginRequest.password`: tambah `max:255` — body raksasa ditolak
      sebelum kredensial dicek (DoS hash).
- [x] `Api/V1/RegisterRequest.alamat`: `regex:POLA` + trim + pesan Indonesia.
- [x] `Api/V1/UpdateProfilRequest.alamat`: `regex:POLA` + trim + pesan Indonesia.
- [x] `Api/V1/TanggalTersediaRequest`: rentang `dari`–`sampai` maks 366 hari
      (satu request tidak menarik data berlebih).
- [x] `IndexSlotRequest.after_or_equal:today` — SENGHAJA dilewati: ambil slot
      masa lalu tidak berbahaya (scope `tersedia()` sudah memfilter).

### D. Konsistensi antar-form

- [x] `UpdateProfilAdminRequest`: `name` + `min:4` (disamakan mekanik), trim
      `name`/`email`, `current_password` + `max:255`.
- [x] `StoreSparepartRequest`: pesan "tidak boleh Memakai simbol" →
      "tidak boleh mengandung simbol" (disamakan dengan Update).
- [x] **Konstanta status dirapikan:** `STATUS_BOLEH_RINCIAN` pindah dari
      `PesananController` ke model `Pesanan` (satu sumber kebenaran bersama
      `STATUS_BOLEH_DIUBAH`); komentar model diperbaiki — saat `dikerjakan`,
      sparepart tetap boleh dicatat (praktik bengkel), hanya identitas pesanan
      yang terkunci. Controller kini memakai `Pesanan::STATUS_BOLEH_RINCIAN`.
- [x] `authorize(): true` pada semua FormRequest TERAUDIT aman: seluruh akses
      ditutup middleware route (`auth`, `role`, `admin.only`) dan endpoint
      mutating memakai `whereNumber('id')`.

### E. Helper bersama

- [x] `ValidasiNama::rapikan()`: trim + collapse spasi ganda — dipakai semua
      `prepareForValidation` teks bebas agar cek panjang tidak dihitung dari spasi.

---

## 3. Yang TIDAK diubah (sudah benar sejak awal)

| Item | Alasan |
|---|---|
| `UpdateSlotRequest`, `TerimaPesananRequest` | Input fixed-format/int; `after()` sudah kuat (gate slot masa lalu, jam buka, kuota ≥ terisi, tumpang tindih) |
| `Admin/StoreDeadlineRequest`, `Admin/RescheduleDeadlineRequest` (API) | `alasan min:10`, trim, idempotency `max:100` sudah ada |
| `IndexPesananRequest`, `IndexNotifikasiRequest`, `ReportRequest` | `per_page` 1..100, rentang 366 hari sudah ada |
| `StoreMobilRequest` / `UpdateMobilRequest` | Normalkan plat + rule `PlatNomor` + duplikat tanpa spasi — pola teladan |
| `DeadlineController@overdue` | Clamp manual `max(1, min(100))` aman |
| Output Blade | Nol `{!!` di seluruh views — simbol yang lolos pun netral saat render |

---

## 4. Test

- [x] `tests/Feature/SanitasiInputTest.php` — +5 test baru (total 8 lulus):
  1. Keluhan admin tolak `<script>` dan `#$%@`, terima tanda baca wajar; simbol hasilnya 422 **bukan dibersihkan diam-diam**.
  2. `detail_layanan` 21 baris → 422 (plafon 20).
  3. Password login 300 karakter → 422.
  4. Filter slot `dari=bukan-tanggal`, `sampai=2026-13-99` → 200 (default), bukan 500.
  5. Alamat registrasi berisi `</b>` → 422.
- [x] Suite penuh: **355 lulus / 355 / 1.408 assertion** (sebelumnya 350/350).
- [x] `vendor/bin/pint --dirty --format agent` lulus.

## 5. Commit

| Commit | Isi |
|---|---|
| `fix: ...` (1) | Perbaikan validasi Admin (keluhan, tolakan, reschedule, catat sparepart, filter slot/pesanan) |
| `fix: ...` (2) | Perbaikan validasi API mobile (booking, login, register/profil, tanggal tersedia) |
| `fix: ...` (3) | Konsistensi (profil admin, typo pesan, konstanta status ke model) + test |

Push dilakukan oleh ucil (aturan tim).
