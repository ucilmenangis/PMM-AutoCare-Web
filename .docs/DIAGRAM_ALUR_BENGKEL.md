# Diagram Revisi UI Alur Bengkel

Dibuat 16 November 2026 dari `git diff` commit **ucilmenangis** (`.docs/PEMBAGIAN_TUGAS_ALUR_BENGKEL.md`,
`.docs/TUGAS_LANJUTAN.md`, `.docs/CLAUDE_HANDOFF.md`) dan dicek ulang ke kode di `app/`.
Narasi lengkapnya tetap di `.docs/PEMBAGIAN_TUGAS_ALUR_BENGKEL.md`; dokumen ini hanya menambah gambar.

| Commit | Tanggal | Isi yang digambar di sini |
|---|---|---|
| `10061d4` docs: pembagian tugas alur bengkel baru untuk web dan mobile | 14 Nov | Enam fitur hasil revisi dosen + pembagian Alif/Ucil |
| `dca6e10` docs: mobile hanya untuk pelanggan, laporan pemilik cukup di web | 14 Nov | Batas cakupan layar mobile |
| `d931f37` docs: aplikasi khusus pelanggan, API admin dan laporan dihapus | 14 Nov | Hanya API pelanggan yang tersisa |
| `18deb4e` docs: grafik laporan web tugas Alif | 14 Nov | Grafik laporan masuk antrean kerja Alif |
| `06cf9d9` docs: catat revisi dosen grafik laporan yang ditunda | 13 Nov | Keputusan grafik (Chart.js, web saja) |
| `778214c` feat: pelacak pesanan lima langkah di detail pesanan web | 13 Nov | Pelacak 5 langkah yang sekarang (revisi nantinya 6) |
| `8397bad` docs: aturan layanan saat mulai kerjakan dan selesai | 13 Nov | Gerbang Mulai Kerjakan dan Tandai Selesai |
| `a2cc35c` fix: mulai kerjakan tanpa layanan, selesai butuh jasa atau sparepart yang disetujui | 13 Nov | Aturan yang berlaku hari ini |

Legenda: **JALAN** = sudah ada di kode per 16 Nov 2026, **RENCANA** = keputusan ucil setelah revisi dosen, belum dibuat.

---

## 1. Status pesanan: sekarang vs hasil revisi

```mermaid
stateDiagram-v2
    direction LR
    [*] --> Menunggu
    Menunggu --> Diterima: admin terima, estimasi awal dibuat
    Menunggu --> Ditolak: admin tolak
    Diterima --> Dikerjakan: Mulai Kerjakan, minimal 1 item disetujui
    Diterima --> Dibatalkan: semua item ditolak atau 24 jam tanpa jawab
    Dikerjakan --> Selesai: Tandai Selesai
    Selesai --> Lunas: pembayaran dicatat
    Lunas --> [*]
    Ditolak --> [*]
    Dibatalkan --> [*]
```

Alur di atas **JALAN** (`App\Models\Pesanan::STATUS_*`, `app/Http/Controllers/Admin/PesananStatusController.php`,
`App\Services\PersetujuanTambahanService`).

```mermaid
stateDiagram-v2
    direction LR
    [*] --> Menunggu
    Menunggu --> Diterima: admin terima plus estimasi awal
    Menunggu --> Ditolak
    Diterima --> Dikerjakan: Mulai Kerjakan setelah estimasi dijawab
    Diterima --> Dibatalkan: estimasi ditolak semua atau lewat 24 jam
    Dikerjakan --> SiapDicek: Siap Dicek menggantikan Tandai Selesai
    SiapDicek --> Dikerjakan: Masih Bermasalah, alasan wajib, servis ulang plus 1
    SiapDicek --> Selesai: Mobil Sudah Oke
    Selesai --> Lunas: pembayaran dicatat
    SiapDicek --> SiapDicek: denda inap berjalan sejak hari ke 4
    Lunas --> [*]
    Ditolak --> [*]
    Dibatalkan --> [*]
```

Yang **RENCANA**: status `siap_dicek`, kolom `servis_ulang`, `denda_inap`, tombol `Mobil Sudah Oke` dan
`Masih Bermasalah`, `POST pesanan/{id}/cek-oke` serta `cek-bermasalah`. Tidak ada satu pun nama itu di `app/`
atau `database/migrations/` hari ini.

---

## 2. Persetujuan estimasi awal (SPK) antara web dan aplikasi

```mermaid
flowchart TD
    subgraph WEB["Panel web - Alif - JALAN"]
        A["Admin catat jasa dan sparepart saat Diterima"] --> B["item berstatus menunggu<br/>batas 1440 menit"]
        B --> C["Mulai Kerjakan"]
        C -->|masih ada item menunggu| D["422: tunggu jawaban pelanggan"]
        C -->|belum ada yang disetujui| E["422: minimal 1 item disetujui"]
        C -->|lolos| F["status Dikerjakan, mekanik hanya kerjakan item disetujui"]
    end
    subgraph MOB["Aplikasi pelanggan - Ucil - JALAN"]
        G["Layar Persetujuan, judul Estimasi dari Bengkel"] --> H["Setujui per item"]
        G --> I["Tolak per item, alasan opsional 255 karakter"]
        I --> J["alasan_pelanggan tersimpan, item tetap di pesanan"]
        H --> K["total bila disetujui diperbarui"]
    end
    B -. kirim notifikasi .-> G
    K -. status item .-> C
    L["pengingat sekali saat sisa 3 jam"] -.-> G
    M["tidak dijawab sampai batas"] --> N["dibatalkan sistem, tanpa biaya pemeriksaan"]
    N -.-> O["Alif mengisi keterangan riwayat"]
```

```mermaid
flowchart LR
    P["pesanan Menunggu"] --> Q["Mobil Datang<br/>RENCANA fitur 2"]
    Q --> R["datang_at terisi"]
    S["bengkel tutup dan datang_at kosong"] --> T["scheduler 15 menit<br/>tandaiTidakDatang"]
    T --> U["Dibatalkan, kuota slot kembali, mekanik dilepas"]
    U --> V["tidak_datang_at dicatat"]
    V --> W{"3 kali dalam 30 hari?"}
    W -->|ya| X["booking ditolak BOOKING_DIBLOKIR 422<br/>sampai 30 hari"]
    W -->|belum| Y["booking berjalan seperti biasa"]
    X --> Z["Maafkan atau Buka Blokir oleh admin"]
    Z --> Y
```

Kolom `datang_at`, `tidak_datang_at`, `dimaafkan_at`, scheduler 15 menit, dan kode `BOOKING_DIBLOKIR`
semuanya **RENCANA** (fitur 2 dan 3).

---

## 3. Antrean kerja dan dependensinya

```mermaid
flowchart LR
    F1["1 Persetujuan estimasi awal<br/>JALAN"] --> F4["4 Siap Dicek dan servis ulang<br/>RENCANA"]
    F2["2 Kedatangan dan tidak datang otomatis<br/>RENCANA"] --> F3["3 Blokir sering tidak datang<br/>RENCANA"]
    F4 --> F5["5 Batas ambil mobil dan denda inap<br/>RENCANA"]
    F4 --> F6["6 Garansi servis 14 hari<br/>RENCANA"]
    F7["Grafik laporan web Chart.js<br/>RENCANA, tugas Alif"]
    F8["Desain Pencil per layar<br/>RENCANA, setelah 1 sampai 6"]
    style F1 stroke:#16a34a,stroke-width:3px
```

Aturan main dari ucil: satu fitur satu commit, test ditulis lebih dulu dan harus lulus
(`php artisan test --compact`, `flutter test`), API satu fitur selesai dulu baru mobile mengerjakan layar yang sama,
fitur berikutnya direview orang lain, dan setiap fitur menambah baris di `.docs/EXCEPTION_FLOW_DAN_UI.md`.

---

## 4. Semua titik yang menunggu manusia

Setiap langkah yang menunggu punya batas, pengingat, dan aksi bawaan. Kolom **Batas** dan **Aksi bawaan**
di bawah ini adalah angka yang harus ada di layar dan di pengujian.

| Titik tunggu | Siapa | Batas | Pengingat | Aksi bawaan | Status |
|---|---|---|---|---|---|
| Jawab estimasi awal | Pelanggan | 24 jam (`persetujuan_estimasi_menit` 1440) | 1x saat sisa 3 jam (1260) | Pesanan **Dibatalkan**, tanpa biaya pemeriksaan | JALAN |
| Jawab item tambahan saat Dikerjakan | Pelanggan, atau admin mencatat jawaban telepon | tidak ada batas (sejak 27 Nov) | 1x setelah 1 jam (60) | Item tetap menunggu; Selesai ditolak sampai dijawab | JALAN |
| Toleransi telat datang | Sistem | 15 menit sesudah jam slot (`toleransi_telat_menit`) | H-1 dan 1 jam sebelum slot (rencana) | Pesanan **Tidak Datang** otomatis (rencana) | RENCANA |
| Batalkan sendiri oleh pelanggan | Pelanggan | kapan saja sebelum mobil datang (sejak 28 Nov) | tidak ada | pesanan tetap berjalan | JALAN |
| Coba dan ambil mobil | Pelanggan | 3 hari sejak Siap Dicek | hari ke-1 dan ke-2 | biaya penitipan per hari sejak hari ke-4 (`DENDA_INAP_PER_HARI`, contoh 50000) | JALAN |
| Ajukan garansi | Pelanggan | 14 hari sejak pembayaran lunas | tidak ada | tombol hilang, pelanggan pakai booking biasa | RENCANA |

---

## 5. Pelacak pesanan 5 langkah menjadi 6 langkah

```mermaid
flowchart LR
    L1["Dipesan"] --> L2["Diterima"] --> L3["Dikerjakan"] --> L4["Selesai"] --> L5["Lunas"]
```

Kode hari ini: `App\Support\PelacakPesanan::LABEL` berisi lima label itu, dipakai `pesanan/pelacak.blade.php`
di web dan `pelacak_pesanan.dart` di aplikasi, dan berhenti di langkah terakhir yang dicapai saat
Ditolak atau Dibatalkan.

```mermaid
flowchart LR
    M1["Dipesan"] --> M2["Diterima"] --> M3["Dikerjakan"] --> M4["Siap Dicek<br/>baru"] --> M5["Selesai"] --> M6["Lunas"]
    M4 -. Masih Bermasalah .-> M3
```

Perubahan yang mengikuti langkah baru: filter status daftar pesanan, `jumlahPerStatus`, laporan,
label dan warna status di aplikasi, serta keterangan riwayat saat servis ulang.

---

## 6. Cakupan layar setelah revisi

```mermaid
flowchart TD
    O["Pemilik bengkel"] --> W["Panel web saja<br/>dashboard, pesanan, jadwal, pelanggan, mekanik, sparepart, laporan, grafik"]
    A["Admin"] --> W
    P["Pelanggan"] --> M2app["Aplikasi mobile Android saja<br/>masuk, daftar, beranda, pesanan, pesan servis, mobil, notifikasi, profil, persetujuan, siap dicek, garansi"]
    P -. tidak punya akses .-> W
    M2app --> S["Layar 01 02 03 04 05 06 07 08 09 10 11 12<br/>diterapkan dari desain Pencil setelah fitur 1 sampai 6"]
```

Keputusan 14 November: aplikasi **hanya** untuk pelanggan, API admin dan laporan dihapus, laporan pemilik cukup
di web. Tidak ada layar admin di aplikasi, jadi semua tombol aksi fitur 2 sampai 6 tetap berada di panel web.
