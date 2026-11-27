# Analisa Alur Pesanan PMM vs Bengkel Sungguhan

Ditulis 28 November 2026, setelah ditemukan bahwa batas jawab tambahan
(2 jam, demo 2 menit) membuat tombol persetujuan hilang dan ternyata tidak
dipakai bengkel sungguhan. Tujuannya: setiap langkah alur punya dasar, supaya
bisa dibandingkan dan dijelaskan ke dosen.

Arti kolom **Dasar**:

- **Riset bengkel**: ada sumber bengkel atau aturan perbengkelan.
- **Riset industri lain**: sumbernya bukan bengkel (salon, kelas, aplikasi booking).
- **Keputusan**: diputuskan dosen atau ucil, tanpa sumber luar.
- **Tebakan**: dibuat tim tanpa sumber dan tanpa keputusan tertulis.

## Tabel per langkah

| # | Langkah PMM | Dasar | Sumber atau catatan | Risiko |
|---|---|---|---|---|
| 1 | Booking dari aplikasi: pilih mobil, tanggal, slot, tulis keluhan; layanan tidak dipilih pelanggan | Riset bengkel + keputusan ucil 13 Nov | Service advisor yang memeriksa dan menyusun estimasi ([Nissan](https://nissan.co.id/why-choose-us/service-process.html), TMS Group). Booking Honda biasanya H-1 | Rendah |
| 2 | Kuota slot = jumlah mekanik aktif, jam 08.30 sampai 17.30 | Riset bengkel (sebagian) | Toyota dan Daihatsu: antrean mengikuti ketersediaan mekanik atau stall ([Astra Daihatsu](https://www.astra-daihatsu.id/syarat-ketentuan)). Jam dari Instagram PMM | Rendah |
| 3 | Admin terima atau tolak pesanan, pilih penanggung jawab | Keputusan | Bengkel resmi mengonfirmasi booking lewat CCO/telepon | Rendah |
| 4 | Pesanan menunggu yang slotnya sudah lewat ditolak otomatis | Tebakan | Masuk akal: slot sudah lewat. Tidak ada sumber | Rendah |
| 5 | Pelanggan membatalkan kapan saja sebelum mobil datang (dulu sampai 2 jam sebelum slot) | Riset bengkel | Toyota: pembatalan lewat situs gratis, tanpa batas jam tertulis ([TOSS](https://toss.tunastoyota.com/terms-conditions)). Diubah 28 Nov | Rendah |
| 6 | Toleransi telat 15 menit, lalu admin pilih Tidak Datang atau Walk-in | Riset bengkel | Honda IDK, Bintaro, Autoland: lewat 15 menit dianggap antrean biasa ([Honda Autoland](https://honda-autoland.com/webbooking)) | Rendah |
| 7 | Tanpa Mobil Datang: pesanan hangus saat bengkel tutup di hari itu (dulu saat slot habis) | Riset bengkel | Dealer tidak membatalkan pelanggan telat, hanya memindahkan ke antrean biasa; Honda Sukun Malang menulis "hangus" bila tanpa konfirmasi. Diubah 28 Nov | Rendah |
| 8 | Blokir booking 30 hari setelah 3 kali tidak datang dalam 30 hari | Riset industri lain + keputusan ucil 14 Nov | ClassPass, Zenoti, Fresha (salon dan kelas). **Tidak ditemukan bengkel yang memblokir pelanggan** | Sedang: bila ditanya dosen, jawab ini kebijakan PMM sendiri, bukan kebiasaan bengkel |
| 9 | Mobil Datang dicatat admin | Riset bengkel | Penerimaan kendaraan oleh SA ([SOP penerimaan](https://qblink.gemasehat.co.id)) | Rendah |
| 10 | Estimasi awal disetujui per item oleh pelanggan | Riset bengkel + keputusan ucil 14 Nov | Tekmetric: pelanggan menyetujui per pekerjaan; SPK/PKB ditandatangani sebelum dikerjakan ([Starfield](https://starfield.co.id)) | Rendah |
| 11 | Estimasi awal tidak dijawab 1 hari: pesanan dibatalkan tanpa biaya | Keputusan ucil 14 Nov | Aturan AS tidak membatalkan otomatis; bengkel menahan mobil dan menelepon. BAR California mengizinkan biaya inap bila estimasi pembongkaran tidak dijawab ([BAR](https://www.bar.ca.gov/storage)) | **Sedang: kelas masalah yang sama dengan batas 2 jam.** Sekarang admin bisa mencatat jawaban telepon sebelum batas, jadi pembatalan hanya terjadi bila admin juga diam |
| 12 | Mulai Kerjakan ditolak selama estimasi belum dijawab | Riset bengkel | Izin wajib sebelum dikerjakan (Illinois, Colorado, California) | Rendah |
| 13 | Tim mekanik 1 sampai 3 per mobil, satu penanggung jawab | Tebakan | Tidak ada sumber angka 3 | Rendah |
| 14 | Target selesai dan jadwal ulang dengan alasan | Riset bengkel (sebagian) | SA memberi estimasi waktu selesai ([Nissan](https://nissan.co.id/why-choose-us/service-process.html)) | Rendah |
| 15 | Tambahan saat dikerjakan menunggu persetujuan, **tanpa batas**, admin mencatat jawaban telepon | Riset bengkel (27 Nov) | Izin lisan dicatat bengkel (tanggal, jam, nama, rincian) ([Illinois](https://www.ilga.gov/legislation/ilcs/ilcs3.asp?ActID=2324&ChapAct=815%26nbsp%3BILCS%26nbsp%3B306%2F&ChapterID=67&ChapterName=BUSINESS+TRANSACTIONS&ActName=Automotive+Repair+Act.), [Colorado](https://www.colorado.aaa.com/automotive/colorado-motor-repair-act)) | Rendah (dulu tinggi: ditolak otomatis 2 jam) |
| 16 | Tes mekanik (keluhan teratasi, uji jalan, cek keselamatan) sebelum Siap Dicek | Riset bengkel | Final inspection dan QC sebelum diserahkan (AHASS, Nissan) | Rendah |
| 17 | Siap Dicek: pelanggan mencoba mobil, lalu "Mobil sudah oke" atau "Masih bermasalah" | Keputusan dosen 13 Nov + riset | Dosen: selesai belum tentu beres. Bengkel resmi: SA menjelaskan pekerjaan dan test drive bersama pelanggan. Tombol di aplikasi adalah tambahan PMM; admin juga bisa mencatatnya | Rendah |
| 18 | Masih bermasalah: servis ulang, jasa gratis, part baru tetap disetujui | Riset bengkel | Comeback/rework di Tekmetric dan GarageTrackr; jasa ditanggung bila salah diagnosa ([ALLDATA](https://www.alldata.com)) | Rendah |
| 19 | Berhenti dan ambil mobil: Selesai dengan Catatan | Riset bengkel + keputusan ucil 18 Nov | Pelanggan boleh menghentikan perbaikan dan membayar yang sudah dikerjakan (UU 8/1999, praktik bengkel) | Rendah |
| 20 | Batas ambil 3 hari, biaya penitipan per hari mulai hari ke-4 (Rp 50.000 contoh) | Riset AS + keputusan ucil | Indonesia tidak punya tarif baku; biaya sah bila diberitahukan di awal dan disetujui (Pasal 1338 KUHPerdata). Pembanding: Pegadaian sekitar Rp 3.000/hari, Grosir Mobil Rp 50.000/hari | Sedang: nominal perlu dari pemilik PMM |
| 21 | Pembayaran di kasir saat serah terima, dicatat admin | Riset bengkel + keputusan ucil 24 Nov | Bengkel Indonesia membayar di kasir saat ambil mobil. Unggah bukti transfer sengaja tidak dibuat | Rendah |
| 22 | Nota digital setelah lunas | Riset bengkel | Invoice setelah pembayaran | Rendah |
| 23 | Garansi 14 hari sejak lunas, keluhan sama, jasa gratis part dibayar | Riset bengkel + keputusan ucil | Auto2000 dan Daihatsu: garansi servis 14 hari ([Auto2000](https://auto2000.co.id)); jasa gratis, part tetap dibayar (Honda Duta Motor). Dihitung dari lunas adalah keputusan PMM | Rendah |

## Temuan yang perlu diputuskan

1. **No. 11, estimasi awal batal otomatis setelah 1 hari.** Masalahnya sejenis
   dengan tambahan: bengkel sungguhan tidak membatalkan sendiri. Sekarang admin
   bisa mencatat jawaban telepon, jadi risikonya kecil. Pilihan: biarkan, atau
   hapus pembatalan otomatis dan biarkan admin yang menutup.
2. **No. 8, blokir 3 kali tidak datang.** Tidak ada contoh di bengkel. Siapkan
   jawaban: "kebijakan PMM supaya slot tidak terbuang, diambil dari aplikasi
   booking seperti ClassPass dan Zenoti; admin bisa Maafkan dan Buka Blokir."
3. **No. 5 dan 7** sudah diubah 28 November mengikuti dealer resmi.
4. **No. 20, nominal biaya penitipan.** Rp 50.000 masih contoh; tanyakan ke
   pemilik bengkel PMM. Istilah "denda inap" sudah diganti "biaya penitipan".
