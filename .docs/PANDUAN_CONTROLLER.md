# Panduan Controller Admin

Aturan menulis kode di `app/Http/Controllers/Admin`. Tujuannya satu: tiga
anggota tim yang masih pemula harus bisa membuka satu file, menemukan aksi yang
dicari, dan mengubahnya tanpa takut merusak bagian lain.

---

## 1. General Coding Rules

- **Satu method = satu aksi.** `store`, `update`, `destroy`, `terima`, `tolak`.
  Jangan menggabungkan dua aksi dalam satu method dengan `if` besar.
- **Validasi ditulis langsung di controller** memakai `$request->validate([...])`.
  Alasannya: saat demo di depan dosen, alur request bisa dibaca dari atas ke bawah
  dalam satu file — tidak perlu berpindah ke folder `Requests`.
  FormRequest hanya dipakai oleh API mobile (`app/Http/Requests/Api/V1`).
- **Aturan lintas-field** (misalnya ambang merah tidak boleh melebihi durasi)
  ditulis dengan `validator(...)->after(...)`, bukan diselipkan sebagai `if` yang
  mengembalikan JSON manual. Dengan begitu bentuk respons tetap seragam
  `{message, errors}` dan JavaScript panel admin bisa membacanya.
- **Angka bisnis disimpan sekali**: `DeadlineService::DURASI_MAKS`,
  `Sparepart::HARGA_MAKS`, `config('app.jam_buka')`. Jangan menulis `2880` atau
  `'08:30'` langsung di dalam aturan validasi.
- **Transaksi database** (`DB::transaction`) hanya membungkus perubahan yang
  harus utuh: status pesanan + riwayat + notifikasi.
- **Query berat milik bersama** (hitung antrean, jumlah mekanik aktif) ada di
  view composer `app/Providers/AppServiceProvider.php`, jangan diulang di controller.
- **Ukuran file sehat: ±400 baris.** Kalau satu controller melewatinya, pecah
  berdasarkan kelompok aksi — contoh `PesananController` (CRUD) dan
  `PesananStatusController` (ubah status).

Contoh pola yang dipakai berulang:

```php
public function store(Request $request): JsonResponse
{
    $request->merge($this->rapikanInput($request));   // rapikan dulu

    $data = $request->validate(
        ['nama' => ['required', 'string', 'max:100', 'regex:'.ValidasiNama::POLA]],
        $this->pesanValidasi(),                        // pesan bahasa Indonesia
    );

    $mekanik = Mekanik::create($data);

    return response()->json([
        'status' => 'success',
        'message' => "Mekanik {$mekanik->nama} berhasil ditambahkan.",
    ]);
}
```

---

## 2. Naming, File & Folder

| Tempat | Isi |
|---|---|
| `app/Http/Controllers/Admin` | Panel web (admin & pemilik bengkel) |
| `app/Http/Controllers/Api/V1` | REST API untuk aplikasi mobile |
| `app/Http/Requests/Api/V1` | FormRequest khusus API |
| `app/Services` | Logika bisnis yang dipakai web + mobile (`BookingService`, `DeadlineService`, `SparepartService`) |
| `app/Support` | Helper kecil tanpa state (`ValidasiNama`, `WaktuBisnis`, `PasswordVerifier`) |
| `resources/views/{modul}` | Nama folder view = nama modul = prefix route (`pesanan`, `schedule`, `mekanik`) |
| `resources/views/components` | Bagian dipakai banyak halaman: header, sidebar, modal |

- **Nama domain memakai bahasa Indonesia** dan sama dengan nama tabel:
  `Pesanan`, `Mobil`, `Layanan`, `SlotJadwal`, `Mekanik`, `Sparepart`.
- Nama method mengikuti resource Laravel: `index`, `show`, `create`, `store`,
  `edit`, `update`, `destroy`. Aksi khusus memakai kata kerja Indonesia:
  `terima`, `tolak`, `kerjakan`, `selesai`, `catatSparepart`.
- **Nama route tidak boleh berubah** hanya karena controller dipecah. View
  memanggil `route('admin.pesanan.terima', $pesanan)`, bukan nama class.

---

## 3. Formatting Rules

- Formatter: **Laravel Pint**. Selalu jalankan
  `vendor/bin/pint --dirty --format agent` sebelum commit.
- Urutan isi class: konstanta, konstruktor, method publik (urut alur halaman),
  lalu method privat di bagian bawah.
- Selalu tulis tipe parameter dan tipe balikan:
  `public function update(Request $request, Mekanik $mekanik): JsonResponse`.
- Gunakan kurung kurawal untuk semua `if`/`foreach`, walau isinya satu baris.
- PHPDoc hanya untuk hal yang tidak terbaca dari tipe: bentuk array
  (`@return array<string, int>`) atau `class-string<Model>`.
- Teks yang tampil ke pengguna: bahasa Indonesia, menjelaskan alasannya
  ("Kuota tidak boleh lebih kecil dari jumlah yang sudah terisi (2 mobil).").

---

## 4. Comment & Documentation Standard

- **Maksimal dua baris**, bahasa Indonesia.
- Jelaskan **kenapa**, bukan **apa**. `// Kuota diikat ke jumlah mekanik aktif`
  berguna; `// set kuota` tidak.
- Jangan menulis komentar di atas kode yang sudah jelas dari namanya.
- Jangan meninggalkan komentar mati atau docblock yang salah tempel — kalau
  method di-rename, komentarnya ikut diperbarui.
- Penjelasan panjang (latar belakang produk, keputusan PO) masuk ke `.docs/`,
  bukan ke dalam file PHP.

---

## 5. Error Handling & Security

**Gerbang akses**
- Middleware di `routes/web.php`: `auth`, `admin` (baca panel), `admin.only`
  (ubah data). Pemilik bengkel hanya boleh membaca.
- Cek izin tambahan memakai `Gate::allows('kelola-panel')` — contoh di
  `PesananController::show`.

**Respons error**
- Aksi AJAX (tombol di modal) mengembalikan
  `response()->json(['status' => 'error', 'message' => '...'], 422)`.
  Helper `tolakAksi()` dipakai agar bentuknya tidak beda-beda.
- Validasi gagal memakai `ValidationException` bawaan (dari `validate()`),
  sehingga bentuknya `{message, errors:{field:[...]}}` — dibaca JS dan
  ditampilkan sebagai toast.
- Aksi yang memakai redirect (form profil) mengembalikan
  `redirect()->route(...)->with('sukses', '...')`.
- Parameter rute yang tidak valid ditolak `abort(422, 'Status tidak dikenali.')`
  atau route model binding (`Pesanan $pesanan` → 404).

**Keamanan data**
- Mass assignment selalu lewat `$data` hasil `validate()` atau `validated()`,
  jangan `$request->all()`.
- Scope query selalu dari relasi model (`$pesanan->detailLayanan()`), bukan id
  mentah dari request, agar data milik pesanan lain tidak bisa disentuh.
- Stok dan kuota diubah di dalam service dengan `lockForUpdate()`.
- Blade aman dari XSS karena memakai `{{ }}`. **Jangan** memakai `{!! !!}`
  untuk data kiriman pengguna.
- Password demo disimpan apa adanya (keputusan mata kuliah), tetapi
  `PasswordVerifier` tetap dipakai untuk memeriksa password saat ini.

---

## Peta controller

| Controller | Tanggung jawab |
|---|---|
| `DashboardController` | Ringkasan hari ini, antrean masuk, daftar mekanik |
| `PesananController` | CRUD pesanan + catat/hapus pemakaian sparepart |
| `PesananStatusController` | `terima`, `tolak`, `rescheduleDeadline`, `kerjakan`, `selesai` |
| `SlotController` | Daftar slot + filter rentang, ubah kuota/jam, buka-tutup |
| `SparepartController` | Master sparepart |
| `MekanikController` | Master mekanik |
| `ProfilController` | Profil admin yang sedang login |
