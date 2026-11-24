# Alur Pembayaran untuk Laporan

Ditulis 24 November 2026. Keputusan ucil: pembayaran diselesaikan di kasir saat serah terima
mobil; tidak ada unggah bukti transfer di aplikasi. Bagian ini menggantikan alur "upload bukti
transfer lalu verifikasi admin" di proposal awal. Gambar: `.docs/gambar/flowchart-pembayaran.png`.

## Kalimat untuk laporan

**Alur pembayaran.** Pembayaran dilakukan di kasir bengkel saat pelanggan mengambil kendaraan.
Setelah mekanik menyelesaikan pengerjaan dan uji akhir, status pesanan berubah menjadi Siap Dicek
dan pelanggan menerima notifikasi untuk datang. Pelanggan mencoba kendaraannya di bengkel, lalu
menyatakan kendaraan sudah sesuai melalui aplikasi sehingga status pesanan menjadi Selesai. Pada
tahap ini pelanggan membayar di kasir dengan tunai atau transfer bank. Untuk transfer, admin
memeriksa dana yang masuk pada mutasi rekening bengkel. Setelah pembayaran diterima, admin mencatat
metode pembayaran pada panel web, status pesanan menjadi Lunas, nota digital dapat diunduh
pelanggan dari aplikasi, dan masa garansi 14 hari dimulai.

**Perubahan dari rancangan awal.** Pada proposal awal, pelanggan yang membayar dengan transfer
mengunggah bukti transfer melalui aplikasi, kemudian admin memverifikasinya. Rancangan ini diubah
karena pada alur akhir pelanggan wajib datang ke bengkel untuk memeriksa kendaraan (tahap Siap
Dicek) sebelum kendaraan diserahkan, sehingga pembayaran dapat langsung diselesaikan di kasir.
Perubahan ini memberikan tiga keuntungan:

1. Status Lunas hanya dicatat setelah dana benar-benar diterima, karena admin memeriksa mutasi
   rekening, bukan gambar tangkapan layar yang dapat dipalsukan.
2. Pelanggan tidak perlu menunggu verifikasi; pembayaran selesai saat itu juga.
3. Tidak ada status pembayaran yang tertahan karena admin belum sempat memeriksa unggahan.

**Pembatalan pembayaran.** Bila admin salah mencatat metode atau jumlah, pembayaran dapat dibatalkan
dengan alasan wajib. Catatan lama tetap tersimpan pada riwayat status pesanan sebagai jejak audit,
lalu pembayaran dicatat ulang.

## Flowchart

```mermaid
flowchart TD
  A([Mekanik selesai dan uji akhir]) --> B[Status Siap Dicek<br/>notifikasi ke pelanggan]
  B --> C[Pelanggan datang dan<br/>mencoba kendaraan]
  C --> D{Kendaraan sudah sesuai?}
  D -- Belum --> E[Masih bermasalah<br/>kembali dikerjakan]
  E --> A
  D -- Sudah --> F[Status Selesai]
  F --> G{Cara bayar di kasir}
  G -- Tunai --> H[Admin menerima uang]
  G -- Transfer --> I[Admin cek mutasi rekening]
  I --> J{Dana masuk?}
  J -- Belum --> I
  J -- Sudah --> K
  H --> K[Admin mencatat pembayaran<br/>di panel web]
  K --> L[Status Lunas]
  L --> M[Nota digital di aplikasi<br/>garansi 14 hari dimulai]
  M --> N([Kendaraan diserahkan])
```
