# Skrip Demo PMM AutoCare

Ditulis 30 Oktober 2026. Demo memakai laptop sebagai server (belum ada hosting; pemasangan server ada di `.docs/DEPLOY_SERVER.md`). Setiap langkah sudah dijalankan pada database demo; hasil verifikasinya ada di bagian 6.

Pembagian peran saat demo: satu orang memegang laptop (panel admin web), satu orang memegang HP atau emulator (aplikasi pelanggan).

## 1. Persiapan

### H-1

```bash
cd ~/dev/pmmauto/pmmauto-web
git pull && composer install && npm ci && npm run build
cd ../pmmauto_mobile && git pull && flutter pub get
```

### 30 menit sebelum demo

1. Nyalakan MySQL (DBngin).
2. Sekali saja, buat database demo dan file `.env.demo` (tidak ikut git karena berisi password). Demo memakai database terpisah supaya data lokal tidak terhapus, dan batas persetujuan sparepart dipendekkan menjadi 1 dan 2 menit (asli 60 dan 120) supaya penolakan otomatis bisa ditonton langsung:

```bash
cd ~/dev/pmmauto/pmmauto-web
/Users/Shared/DBngin/mariadb/10.11.6_arm/bin/mysql -h127.0.0.1 -uroot -e "CREATE DATABASE IF NOT EXISTS PMM_AUTOCARE_DEMO"
grep -vE "^(APP_ENV|DB_DATABASE|PERSETUJUAN_PENGINGAT_MENIT|PERSETUJUAN_BATAS_MENIT)=" .env > .env.demo
printf '\nAPP_ENV=demo\nDB_DATABASE=PMM_AUTOCARE_DEMO\nPERSETUJUAN_PENGINGAT_MENIT=1\nPERSETUJUAN_BATAS_MENIT=2\n' >> .env.demo
```

3. Isi ulang database demo. Seed sengaja tidak memakai `.env.demo`, supaya sparepart contoh milik Siti tetap memakai batas 120 menit dan tidak sudah ditolak sebelum demo:

```bash
DB_DATABASE=PMM_AUTOCARE_DEMO php artisan migrate:fresh --seed --force
```

4. Jalankan server dan scheduler di dua terminal. Wajib lewat `APP_ENV=demo`: `php artisan serve` membuang variabel lain seperti `DB_DATABASE=...` sehingga server diam-diam memakai database utama.

```bash
# terminal 1
APP_ENV=demo php artisan serve --host=0.0.0.0 --port=8000
# terminal 2
APP_ENV=demo php artisan schedule:work
```

Cek cepat: `APP_ENV=demo php artisan tinker --execute 'echo config("database.connections.mysql.database");'` harus mencetak `PMM_AUTOCARE_DEMO`.

5. Aplikasi:
   - Emulator: `flutter run -d emulator-5554 --dart-define=API_BASE_URL=http://10.0.2.2:8000`
   - HP asli di Wi-Fi yang sama: cari IP laptop (`ipconfig getifaddr en0`), lalu build `flutter build apk --release --dart-define=API_BASE_URL=http://IP_LAPTOP:8000` dan pasang `build/app/outputs/flutter-apk/app-release.apk`.
6. Buka `http://127.0.0.1:8000/login` di browser laptop.

### Akun demo (password semua `password`)

| Akun | Peran | Dipakai di |
|---|---|---|
| `admin@pmm-auto.test` | Admin | Panel web |
| `pemilik@pmm-auto.test` | Pemilik (hanya baca) | Panel web |
| `budi@example.com` | Pelanggan, 2 mobil, keduanya punya pesanan aktif | Aplikasi |
| `siti@example.com` | Pelanggan, pesanan sedang dikerjakan dengan 2 sparepart menunggu persetujuan | Aplikasi |
| `rian@example.com` | Pelanggan, Xpander dan Ertiga diterima hari ini 08:30 tapi belum datang | Aplikasi |
| `agus@example.com` | Pelanggan, empat mobil untuk contoh siap dicek, servis ulang, dan garansi | Aplikasi |
| Akun baru saat demo | Pelanggan tanpa data, dibuat di langkah 1 | Aplikasi |

### Isi database demo setelah seed

| Kode | Pemilik | Status | Untuk demo |
|---|---|---|---|
| Hari ini +1, 08:30 | Budi, N 1234 AB | Menunggu | Proses pesanan (terima atau tolak) |
| Hari ini +2, 10:30 | Budi, N 5678 CD | Diterima, deadline sudah dijadwalkan ulang | Tim mekanik, Mulai Kerjakan, riwayat deadline dua versi |
| Hari ini, 08:30 | Siti, N 4321 EF, tim Andi dan Bayu (pembantu) | Dikerjakan, lewat deadline | Persetujuan sparepart (Filter Udara, Busi) dan jasa Balancing & Spooring; Kampas Rem Depan sudah ditolak otomatis; kartu Lewat Deadline di dashboard |
| Hari ini -2 | Budi | Selesai, lunas | Nota, batalkan pembayaran |
| Hari ini -5 | Siti | Selesai | Laporan pemilik |
| Hari ini +3 | Siti | Ditolak | Alasan penolakan di aplikasi |
| Hari ini +4 | Budi | Dibatalkan | Filter Dibatalkan |
| Hari ini, 08:30 | Rian, N 8899 GH (Xpander), tim Joko | Diterima, belum datang | E4 Tidak Datang |
| Hari ini, 08:30 | Rian, N 2211 IJ (Ertiga), tim Hendra | Diterima, belum datang | E5 Jadikan Walk-in |
| `PMM-YYYYMMDD-NNN`, hari ini -12 dan -6 | Budi, N 1234 AB | Dibatalkan, tidak datang | Peringatan 2 kali tidak datang |
| `PMM-YYYYMMDD-NNN`, hari ini -6 | Agus, B 1717 AG | Siap dicek sejak 5 hari lalu | Denda inap 2 hari dan nota |
| `PMM-YYYYMMDD-NNN`, hari ini -3 | Agus, B 2828 AG, mekanik Joko | Dikerjakan, servis ulang 1 kali, tes putaran pertama sudah ada | Riwayat alasan pelanggan; E31 tes ulang dan E32 Berhenti dan ambil mobil |
| `PMM-YYYYMMDD-NNN`, hari ini -3 | Agus, B 3939 AG | Selesai, lunas | Ajukan garansi, mobil tanpa pesanan aktif |
| `PMM-YYYYMMDD-NNN`, hari ini -8 dan +1 | Agus, B 4949 AG | Selesai, lalu diterima sebagai garansi | Hubungan pesanan asal dan jasa gratis |
| Slot besok 10:30 | | Penuh | Booking ke slot penuh ditolak |
| Slot lusa 13:30 | | Ditutup admin | Tidak muncul di aplikasi |
| Layanan Pasang Kaca Film | | Nonaktif | Tampil di menu Layanan, tidak ditawarkan di aplikasi |

## 2. Alur utama (sekitar 12 menit)

| # | Siapa, di mana | Lakukan | Yang harus terlihat |
|---|---|---|---|
| 1 | Pelanggan baru, aplikasi | Daftar akun: isi nomor HP dengan huruf dulu, lalu yang benar | Pesan per kolom; setelah benar masuk ke Beranda |
| 2 | Pelanggan, aplikasi | Mobil Saya, Tambah: plat `n1234xy`, lalu plat yang dipakai mobil lain (`N 4321 EF`) | Plat dirapikan jadi `N 1234 XY`; plat ganda ditolak |
| 3 | Pelanggan, aplikasi | Pesan Servis: pilih mobil, tanggal **besok**, slot **08:30**, tulis keluhan minimal 10 karakter | Slot penuh (besok 10:30) dan yang ditutup (lusa 13:30) tidak muncul; layar konfirmasi lalu status Menunggu |
| 4 | Admin, web | Dashboard, pesanan baru muncul; Proses Pesanan, Terima: penanggung jawab **Hendra** (tidak sedang mengerjakan mobil dan tidak bertugas di slot besok 08:30), pembantu boleh kosong, isi perkiraan selesai | Status Diterima; pelanggan dapat notifikasi |
| 5 | Pelanggan, aplikasi | Buka detail pesanan | Pelacak 6 langkah di langkah 2 "Datang sesuai jadwal"; tombol Batalkan dengan batas 2 jam sebelum slot; nama tim mekanik |
| 6 | Admin, web | Mobil Datang, lalu Catat Estimasi Jasa: Tune Up Mesin dengan alasan, dan Catat Estimasi Sparepart: "busi" dengan alasan | Kedua item "Menunggu persetujuan" dengan batas jawab besok; Mulai Kerjakan ditolak selama masih menunggu |
| 7 | Pelanggan, aplikasi | Kartu "Perlu persetujuan Anda", Lihat dan putuskan: Tolak busi dengan alasan, Setuju tune up | Layar Estimasi dari Bengkel; setelah Setuju total bertambah; busi tercatat ditolak beserta alasannya |
| 8 | Admin, web | Mulai Kerjakan, lalu Catat Pemakaian Sparepart "filter udara" dengan alasan (tambahan saat dikerjakan, batas jawab demo 2 menit) | Status Dikerjakan; baris tambahan "Menunggu persetujuan" |
| 9 | Pelanggan, aplikasi | Persetujuan Tambahan, Setuju | Total dan stok berubah |
| 10 | Admin, web | Siap Dicek: form tes mekanik muncul. Kirim kosong dulu, lalu pilih Hendra, centang keluhan teratasi, uji jalan, dan cek keselamatan, tulis catatan (contoh "Mesin halus setelah uji jalan 10 menit.") | Kosong ditolak per kolom. Setelah lengkap: pelanggan dapat notifikasi; di aplikasi kartu Siap Dicek menulis "Dites Hendra Gunawan, jam: catatan"; pelacak langkah 4 dengan batas ambil 3 hari |
| 11 | Pelanggan, aplikasi | Kartu "Mobil siap dicek": Mobil Sudah Oke | Status Selesai, pelacak "Silakan bayar di kasir bengkel."; garansi belum tampil karena berlaku setelah lunas |
| 12 | Admin, web | Catat Pembayaran (Tunai) | Lunas, pelacak langkah 6; di aplikasi muncul Garansi servis 14 hari dengan tombol Ajukan Garansi |
| 13 | Pelanggan, aplikasi | Lihat Nota, lalu Unduh Nota PDF | Satu kartu nota: kode, pelanggan, mobil, mekanik, waktu selesai, rincian, Lunas dengan metode dan waktu; PDF terbuka di lembar bagikan |
| 14 | Pemilik, web lalu aplikasi | Masuk sebagai pemilik di web, lalu coba masuk di aplikasi | Web tanpa tombol ubah, Laporan dengan grafik; aplikasi menolak "Akun ini hanya untuk panel web." |

## 3. Skenario exception (pilih sesuai pertanyaan dosen)

| # | Skenario | Cara demo | Yang harus terlihat |
|---|---|---|---|
| E1 | Pelanggan tidak menjawab persetujuan sparepart | Admin catat sparepart baru (dengan alasan) di pesanan Siti, jangan dijawab. Command berjalan tiap 5 menit, jadi setelah 2 menit jalankan di terminal 3: `APP_ENV=demo php artisan sparepart:kedaluwarsa`. Sparepart hasil seed memakai batas asli 120 menit | Terminal: "Ditolak otomatis: 1" (bisa juga "Pengingat dikirim: 2" untuk dua sparepart hasil seed); admin: "Ditolak otomatis (tidak dijawab)"; total tidak berubah |
| E2 | Pelanggan menjawab terlambat | Buka layar persetujuan, tekan Setuju setelah batas | Pesan "Batas waktu persetujuan sudah lewat", sparepart tercatat ditolak otomatis |
| E3 | Admin menyelesaikan saat masih ada sparepart menunggu | Tandai Selesai pada pesanan Siti sebelum dijawab | Ditolak dengan pesan jumlah sparepart yang menunggu |
| E4 | Pelanggan tidak datang | Pesanan Rian Xpander: panel "Pelanggan belum datang?", Tidak Datang | Dibatalkan, kuota slot kembali, mekanik yang belum mulai dibebaskan, notifikasi di aplikasi Rian |
| E5 | Pelanggan datang terlambat | Pesanan Rian Ertiga: panel "Pelanggan belum datang?", Jadikan Walk-in | Jadwal jadi "Antrean langsung", kuota slot kembali, riwayat "Pesanan Diubah" |
| E6 | Admin salah pilih metode bayar | Pesanan selesai Budi: Salah catat? Batalkan pembayaran (alasan kosong dulu) | Alasan wajib; setelah benar status Belum dibayar, riwayat "Pembayaran Dibatalkan", lalu catat ulang |
| E7 | Mekanik bentrok | Terima pesanan Budi besok 08:30 dengan Andi (sama dengan E18). Rian memesan Xpander (setelah E4) di slot besok 08:30; admin coba terima dengan Andi. Jangan memakai Bayu: setelah langkah 9 pesanan Bayu sudah selesai, jadi Bayu bebas lagi | Ditolak: "Andi Wijaya sudah memegang pesanan lain di jadwal yang sama (kode Budi). Pilih mekanik lain." |
| E8 | Penanggung jawab sakit | Detail pesanan diterima: Ganti Penanggung Jawab | Yang baru jadi penanggung jawab |
| E9 | Mobil masih punya pesanan aktif | Budi booking N 1234 AB | Ditolak, tombol "Lihat Pesanan Aktif" |
| E10 | Slot penuh | Pilih tanggal besok di aplikasi | Slot 10:30 tidak muncul; dipaksa lewat API pun ditolak `SLOT_TIDAK_TERSEDIA` (kuota_penuh) |
| E11 | Hapus mobil yang punya riwayat | Budi hapus N 1234 AB | Ditolak dengan alasan riwayat |
| E12 | Pemilik mencoba mengubah | Masuk sebagai pemilik di web | Tombol aksi tidak ada |
| E13 | Server mati atau internet putus | Hentikan terminal 1, tarik ulang di aplikasi | Pesan koneksi berbahasa Indonesia, tidak crash |
| E14 | Login salah berkali-kali | Web: salah password 6 kali | Dikunci 60 detik setelah 5 kali gagal |
| E15 | Input berisi simbol atau skrip | Keluhan atau alasan berisi `<script>` | Ditolak dengan pesan per kolom |
| E16 | Pelanggan membatalkan pesanan | Pesanan Menunggu, Batalkan di aplikasi | Dibatalkan, kuota kembali; setelah diterima tombol batal hilang |
| E17 | Data banyak | Master Sparepart: ketik di kotak cari, pindah halaman | Cari dan 15 per halaman; pilih sparepart di detail pesanan bisa dicari |
| E18 | Anggota tim masih mengerjakan mobil lain | Terima pesanan dengan Andi (sedang mengerjakan mobil Siti), lalu Mulai Kerjakan | Ditolak: "Andi Wijaya (penanggung jawab) masih mengerjakan (kode Siti). Selesaikan pesanan itu dulu..."; atasi dengan Ganti Penanggung Jawab (E8) |
| E19 | Plat sudah dipakai akun lain | Akun baru menambah N 4321 EF (milik Siti) di aplikasi | Ditolak: "Plat N 4321 EF sudah terdaftar di akun pelanggan lain. Periksa kembali plat nomornya." Mobil berganti pemilik ditunda (lihat bagian 4) |
| E20 | Admin mengelola akun pelanggan | Menu Pelanggan: Ubah Rian ke email Budi, lalu Hapus Budi | Email ditolak "Email ini sudah dipakai akun lain."; Hapus Budi nonaktif karena punya riwayat pesanan; akun tanpa pesanan bisa dihapus setelah konfirmasi; Password Baru diisi untuk pelanggan yang lupa |
| E21 | Pelanggan menekan kembali saat mengisi Pesan Servis | Tulis keluhan, tekan kembali | "Keluar dari Pesan Servis?" dengan Lanjut mengisi dan Keluar; tanpa isian langsung keluar |
| E22 | Mekanik menemukan pekerjaan lain saat dikerjakan | Detail pesanan Siti (dikerjakan): Catat Jasa Tambahan, pilih Balancing & Spooring, isi alasan, Kirim ke Pelanggan. Di aplikasi Siti: Lihat dan putuskan, lalu Setuju | Admin: baris "Menunggu persetujuan" dengan batas jawab, total belum berubah. Aplikasi: layar Persetujuan Tambahan dengan alasan dan estimasi baru; setelah Setuju total bertambah Rp 250.000. Alasan kosong ditolak |
| E23 | Harga layanan naik | Menu Layanan: Edit Ganti Oli Mesin, ubah harga; coba Hapus layanan yang sudah dipesan | Harga baru tersimpan; nota lama tetap harga lama; Hapus nonaktif, yang bisa hanya Nonaktifkan |
| E24 | Pelanggan tidak datang tanpa kabar | Biarkan pesanan diterima melewati jam selesai slot tanpa Mobil Datang, lalu jalankan `APP_ENV=demo php artisan pesanan:kedatangan` | Dibatalkan otomatis "Pesanan Hangus", kuota slot kembali, mekanik dilepas, notifikasi ke pelanggan |
| E25 | Batal mepet jadwal | Pesanan diterima kurang dari 2 jam sebelum slot: Batalkan di aplikasi | Tombol hilang; lewat API ditolak `BATAS_BATAL_LEWAT` |
| E26 | Sering tidak datang | Budi sudah 2 kali tidak datang (seed); buat satu lagi tidak datang, lalu Budi booking | Peringatan 2 kali di form; setelah yang ketiga booking ditolak "Diblokir sampai ..."; admin Maafkan atau Buka Blokir di menu Pelanggan, Budi bisa booking lagi |
| E27 | Mobil masih bermasalah setelah dicek | Agus, pesanan siap dicek: Masih Bermasalah (alasan kosong dulu) | Alasan wajib; status kembali Dikerjakan, servis ulang 1, admin pasang target baru lewat Jadwalkan Ulang |
| E28 | Mobil tidak diambil | Agus B 1717 AG (siap dicek 5 hari lalu) | Label "Belum diambil, 2 hari terlambat"; aplikasi dan nota menulis biaya inap 2 hari Rp 100.000 |
| E29 | Keluhan sama setelah servis | Agus B 3939 AG (selesai 3 hari lalu): Ajukan Garansi, pilih jadwal | Pesanan baru "Garansi dari PMM-..."; jasa Rp 0, sparepart tetap dibayar |
| E30 | Garansi lewat | Pesanan selesai lebih dari 14 hari sejak pembayaran lunas | Tombol Ajukan Garansi tidak ada; lewat API ditolak `GARANSI_TIDAK_BERLAKU` |
| E31 | Servis ulang: cari akar masalah | Agus B 2828 AG (dikerjakan, servis ulang 1): Catat Jasa Tambahan tanpa centang "Kerusakan lain", lalu Catat Pemakaian Sparepart dengan centang "Ditanggung bengkel" | Jasa otomatis Rp 0 tanpa persetujuan; sparepart ditanggung bengkel Rp 0 (alasan wajib); di aplikasi tertulis "Ditanggung bengkel" |
| E32 | Pelanggan berhenti dan ambil mobil | Pesanan yang sama: Siap Dicek dengan form tes, lalu di aplikasi Agus tekan Berhenti dan ambil mobil (alasan kosong dulu) | Alasan wajib; status Selesai dengan Catatan di pelacak, detail, daftar, Beranda, dan nota; tidak ada tombol garansi; admin meninjau tagihan sebelum Catat Pembayaran |
| E33 | Berhenti sebelum pernah servis ulang | Agus B 1717 AG (siap dicek, belum servis ulang) | Tombol Berhenti tidak ada; lewat API ditolak `BERHENTI_TIDAK_BOLEH` |
| E34 | Servis ulang berkali-kali | Pesanan siap dicek: Masih Bermasalah dua kali | Detail web dan panel Perlu Tindakan menulis "Sudah 2 kali servis ulang. Pertimbangkan berhenti dan ambil mobil."; panel Perlu Tindakan mendapat baris "Servis ulang 2 kali atau lebih" |
| E35 | Garansi belum lunas | Pesanan selesai tanpa pembayaran | Tombol garansi tidak tampil; API menolak "Garansi berlaku setelah pesanan lunas." |
| E36 | Keluhan berbeda saat garansi | Admin menekan Bukan Garansi dengan alasan | Jasa kembali menunggu persetujuan dengan harga normal; label "Bukan garansi: alasan" |
| E37 | Garansi total Rp 0 | Garansi tanpa sparepart selesai | Otomatis lunas metode Garansi; tombol Catat Pembayaran tidak tampil |

## 4. Pertanyaan dosen yang mungkin muncul

| Pertanyaan | Jawaban singkat | Bukti |
|---|---|---|
| Kalau pelanggan tidak merespons persetujuan? | Estimasi awal: batas 1 hari, lalu pesanan dibatalkan sistem tanpa biaya. Tambahan saat dikerjakan: diingatkan setelah 60 menit, ditolak otomatis setelah 120 menit; stok dan total tidak berubah | `persetujuan:kedaluwarsa`, E1 |
| Kalau admin tidak memproses pesanan? | Pesanan menunggu yang slotnya sudah berakhir ditolak otomatis tiap 15 menit, kuota dikembalikan | `pesanan:kedaluwarsa` |
| Kalau pelanggan tidak datang atau terlambat? | Lewat toleransi 15 menit: admin Tidak Datang atau Walk-in. Kalau admin lupa, slot yang habis tanpa Mobil Datang otomatis hangus. 3 kali tidak datang dalam 30 hari diblokir 30 hari, admin bisa Maafkan | E4, E5, E24, E26 |
| Dua pelanggan memesan kuota terakhir bersamaan? | Baris slot dikunci (`lockForUpdate`) dalam transaksi; hanya satu yang masuk | `BookingService` |
| Servis yang lama atau menginap? | Slot hanya jadwal kedatangan; lama pengerjaan diatur deadline yang bisa lintas hari dan dijadwalkan ulang | Jadwalkan Ulang |
| Kenapa pelanggan tidak memilih layanan? | Pelanggan tidak tahu kerusakannya; bengkel memeriksa dulu lalu mengirim estimasi, pelanggan menyetujui per item seperti SPK di bengkel resmi | Langkah 6 dan 7 |
| Kenapa sparepart tambahan perlu persetujuan? | Mencegah tagihan naik tanpa izin pelanggan (perlindungan konsumen) | Langkah 8 dan 9 |
| Selesai menurut mekanik belum tentu beres? | Mekanik mengetes dulu (form tes wajib: keluhan teratasi, uji jalan, cek keselamatan, catatan), baru Siap Dicek: pelanggan mencoba, lalu Mobil Sudah Oke atau Masih Bermasalah (kembali dikerjakan, servis ulang dicatat). Sama dengan final inspection di bengkel resmi | Langkah 10 dan 11, E27 |
| Mobil tidak diambil? | Batas ambil 3 hari sejak Siap Dicek, pengingat hari 1 dan 2, mulai hari ke-4 biaya inap per hari masuk tagihan; aturannya terlihat sebelum booking | E28 |
| Keluhan muncul lagi setelah servis? | Garansi 14 hari untuk keluhan yang sama: jasa gratis, sparepart tetap dibayar, pesanan baru terhubung ke pesanan asal | E29, E30 |
| Kenapa tidak ada payment gateway? | Pembayaran di bengkel; admin mencatat lunas dan metodenya, nota menampilkan statusnya | Langkah 12 |
| Kalau admin salah catat pembayaran? | Dibatalkan dengan alasan, data lama tersimpan di riwayat, lalu dicatat ulang (praktik void di POS) | E6 |
| Kenapa transfer tidak upload bukti di aplikasi? | Pelanggan wajib datang saat Siap Dicek, jadi bayar di kasir saat serah terima; transfer dicek admin dari mutasi, sehingga bukti palsu tidak bisa lolos | Langkah 11 dan 12 |
| Satu mekanik bisa memegang banyak mobil? | Tidak di slot yang sama dan tidak saat sedang mengerjakan mobil lain; satu mobil 1 sampai 3 mekanik | E7, E8 |
| Kenapa mekanik tidak punya akun? | Mekanik bekerja di lantai bengkel; penugasan dan progres dicatat admin atas nama mekanik | Penugasan Mekanik |
| Kalau datanya ribuan? | Daftar memakai pencarian dan halaman; pilihan pelanggan dan sparepart memakai dropdown yang bisa dicari | E17, `.docs/EXCEPTION_FLOW_DAN_UI.md` bagian 2 |
| Keamanan login? | Password di-hash, login web dikunci setelah 5 kali gagal per menit, API dibatasi 10 percobaan per menit, token Sanctum, peran admin, pemilik, pelanggan dipisah | E12, E14 |
| Kenapa waktu disimpan UTC? | Supaya jam HP yang salah tidak memengaruhi data; tampilan dikonversi ke WIB, hitung mundur memakai jam server | Detail pesanan |
| Notifikasinya real time? | Notifikasi dibaca saat aplikasi dibuka (polling); push notification di luar lingkup, karena itu setiap alur yang menunggu manusia punya batas waktu | `.docs/EXCEPTION_FLOW_DAN_UI.md` |
| Pemilik bisa apa? | Melihat semua data dan laporan dengan grafik di panel web, tidak bisa mengubah. Aplikasi hanya untuk pelanggan | Langkah 14 |
| Kenapa admin bisa kelola layanan dan harga? Pesanan lama berubah? | Menu Layanan: tambah, ubah, cari, nonaktifkan; hapus hanya yang belum pernah dipesan. Harga disalin ke rincian saat dipesan, jadi pesanan lama tidak berubah | E23 |
| Mekanik menemukan kerusakan lain, langsung dikerjakan? | Tidak. Jasa atau sparepart tambahan menunggu persetujuan pelanggan maksimal 2 jam, lalu otomatis ditolak | E22, E1 |
| Admin bisa mengelola data pelanggan? | Menu Pelanggan: cari dan 15 per halaman, ubah nama, email, HP, alamat; hapus hanya akun tanpa riwayat pesanan. Akun dibuat pelanggan sendiri dari aplikasi | E20 |
| Masih bermasalah, siapa yang bayar part baru? | Mekanik mencari akar masalah dulu. Jasa servis ulang gratis; part baru dibayar setelah disetujui pelanggan; kalau kesalahan bengkel atau part cacat, ditanggung bengkel. Kerusakan lain yang tidak berhubungan ditagih normal | E31 |
| Sudah diperbaiki ulang tapi pelanggan menyerah? | Berhenti dan ambil mobil: status Selesai dengan Catatan, part terpasang tetap dibayar, jasa untuk keluhan yang belum beres tidak ditagih, tanpa garansi | E32, E33 |
| Pelanggan lupa password? | Default: pelanggan menghubungi admin; admin mengisi password baru di form Ubah Pelanggan dan sesi lama dicabut. Bila `OTP_AKTIF=true`, pelanggan memakai kode OTP lewat email (SMTP Gmail) dan token lama dicabut otomatis; jalur admin tetap cadangan | E20 |
| Mobil dijual ke orang lain? | Belum ada alur pindah pemilik; plat yang sudah terdaftar di akun lain ditolak dengan pesan untuk memeriksa plat | E19 |

## 5. Kalau ada yang macet saat demo

| Gejala | Penyebab | Atasi |
|---|---|---|
| Aplikasi: "Tidak dapat terhubung ke server" | Server mati atau IP laptop berubah | Jalankan terminal 1; cek IP lalu build ulang APK |
| Tidak ada slot di aplikasi | Slot hari ini sudah lewat semua | Pilih tanggal besok |
| Panel "Pelanggan belum datang?" tidak muncul | Demo sebelum 08:45 (jam mulai 08:30 + toleransi 15 menit) | Demo E4 dan E5 setelah 08:45, atau jelaskan lewat test `KedatanganPelangganTest` |
| Tombol web tidak bereaksi | Aset belum dibuild | `npm run build` |
| Penolakan otomatis tidak terjadi | Terminal 2 tidak jalan, atau baru jalan tiap 5 menit | Jalankan manual: `APP_ENV=demo php artisan sparepart:kedaluwarsa` |
| Data di panel bukan data demo | Server dijalankan dengan `DB_DATABASE=...` bukan `APP_ENV=demo` | Hentikan, jalankan ulang persis seperti langkah 4 |

## 6. Hasil verifikasi

Dijalankan 30 Oktober 2026 pukul 17.00 sampai 18.15 WIB pada `PMM_AUTOCARE_DEMO` hasil seed segar, server `APP_ENV=demo php artisan serve`.

| Bagian | Cara cek | Hasil |
|---|---|---|
| API aplikasi (langkah 1, 2, 3, 8, 10, 11; E9, E10, E11, E16) | 41 permintaan langsung ke API dengan akun demo | 41 lulus: validasi daftar, plat dirapikan dan plat ganda ditolak, slot penuh dan ditutup tidak ditawarkan, booking slot penuh ditolak, keluhan pendek dan berisi skrip ditolak, mobil dengan pesanan aktif ditolak, plat terkunci, hapus mobil ditolak, akses pesanan orang lain 403, admin dan pemilik tidak bisa endpoint pelanggan, pelanggan tidak bisa laporan, tolak sparepart lalu keputusan kedua ditolak, batal idempoten dan kuota kembali, batal setelah diterima ditolak, nota, riwayat berjudul, notifikasi berhalaman, token tidak berlaku setelah keluar |
| Panel web langkah 4, 6, 7, 9 | Browser | Lulus: terima dengan tim dan target, Mulai Kerjakan, sparepart menunggu dengan batas 2 menit, disetujui lalu total naik, selesai, lunas |
| Panel web E3 sampai E8, E12, E14, E15, E18 | Browser | Lulus, pesan sesuai tabel bagian 3 |
| E1 scheduler | Command manual, lalu `APP_ENV=demo php artisan schedule:work` dari terminal biasa | Lulus: command manual dan putaran otomatis 18:15 sama-sama mengubah sparepart lewat batas menjadi "Ditolak otomatis"; total tidak berubah |
| Aplikasi di emulator | APK rilis, server port 8011 `APP_ENV=demo`, akun baru Dewi, 31 Oktober 12.00 sampai 12.30 WIB | Lulus: langkah 1 sampai 11 dari aplikasi dan web, ditambah E2, E9, E10, E11, E13, E15, E16, tolak sparepart, ketuk Konfirmasi tiga kali (satu pesanan), password salah, email terdaftar. E4 dan E5 di aplikasi dilihat sesi 30 Oktober |
| Gladi penuh 9 November | Seed segar, server 8011 `APP_ENV=demo` dan `schedule:work`, emulator APK rilis, browser; 20.45 sampai 21.35 WIB | Lulus semua: langkah 1 sampai 11 (termasuk layar persetujuan 08 dan nota 09 dengan PDF) dan E1 sampai E21. E2 di layar 08: setuju sesudah batas ditolak dengan pesan dan layar berubah "sudah diputuskan". Satu temuan di skrip: E7 sebelumnya menyebut Bayu, padahal setelah langkah 9 Bayu sudah bebas; baris E7 diganti memakai Andi |
| Gladi alur baru 16 November | Seed segar, server 8011 `APP_ENV=demo`, emulator APK rilis, browser; 17.30 sampai 18.10 WIB | Langkah 1 sampai 14 lulus di aplikasi dan web: daftar Dewi, plat dirapikan dan plat Siti ditolak, booking besok 08.30 (10.30 penuh, lusa 13.30 ditutup tidak muncul), terima, Mobil Datang, estimasi tune up dan busi, busi ditolak dengan alasan, Mulai Kerjakan ditolak selama menunggu, tambahan filter udara disetujui (total Rp 445.000), Siap Dicek, Mobil sudah oke, bayar Tunai, nota dan PDF, pemilik tanpa tombol aksi dan aplikasi menolak pemilik. E24, E26, E27, E29, E30 dicek lewat command dan API yang dipakai aplikasi; banner blokir dan baris biaya inap di aplikasi hanya dicek lewat widget test karena emulator sedang dipakai sesi lain |
| Gladi bersih 24 November | Seed segar, server 8011 `APP_ENV=demo` dan `schedule:work`, emulator APK rilis, browser, akun baru Dewi | Langkah 1 sampai 14 lulus: HP berhuruf dibuang, plat dirapikan dan plat Siti ditolak, slot besok 10.30 dan lusa 13.30 tidak muncul, Hendra diterima, Mulai Kerjakan ditolak selama estimasi menunggu, busi ditolak dengan alasan, tune up dan filter udara disetujui (total Rp 445.000), form tes kosong ditolak per kolom, Mobil sudah oke, lunas, nota dan PDF `nota-PMM-20261125-003.pdf`, pemilik tanpa tombol ubah dengan 3 grafik dan ditolak di aplikasi. E6 (batal bayar lalu catat ulang) juga lulus. Temuan: setelah Mobil Datang, detail web masih menulis "Pelanggan dijadwalkan datang ..." di atas "Mobil sudah datang di bengkel." (bagian web Alif); kartu garansi aplikasi menulis "berakhir" padahal masih berlaku bila mobil sedang diservis, sudah diperbaiki (`f9ac3d8`) |

Temuan yang sudah diperbaiki selama verifikasi:

1. APK rilis tidak punya izin internet, jadi tidak akan bisa terhubung ke server. Ditambahkan di manifest utama.
2. Dashboard admin menampilkan tanggal tetap "Rabu, 16 September 2026", dan dua kartu berlabel "Mekanik Bertugas" dan "Mekanik Tersedia" ternyata berisi jumlah pesanan dikerjakan dan selesai hari ini. Tanggal dibuat dinamis, label disesuaikan dengan isinya, hitungan mekanik bertugas tidak lagi menghitung pembantu yang dilepas.
3. Seed membuat riwayat dengan waktu acak, sehingga "Dikerjakan" bisa tampil sebelum "Menunggu". Sekarang berurutan: dipesan sehari sebelum jadwal, diputuskan sejam kemudian.
4. `php artisan serve` membuang `DB_DATABASE=...`, sehingga versi awal skrip ini diam-diam memakai database utama. Diganti dengan `.env.demo` lewat `APP_ENV=demo`.
5. Target selesai pesanan yang dijadwalkan besok dihitung dari saat admin menekan Terima, sehingga pesanan bisa "lewat target" sebelum mobilnya datang. Sekarang dihitung dari jam mulai slot; aplikasi menunda hitung mundur sampai mobil datang.
6. Nota menulis tanggal jadwal, bukan tanggal servis selesai; pesanan walk-in tertulis "Belum tersedia". Sekarang memakai `waktu_selesai`.
7. Beranda aplikasi tetap menulis "0 Mobil terdaftar" setelah mobil ditambah, dan tidak punya tombol Coba lagi saat gagal muat.
8. Pesan validasi dan petunjuk yang panjang terpotong ("angk…", "Pisahkan denga…").
9. Mekanik yang disebut bebas di langkah 4 ternyata sedang membantu pesanan Siti, dan contoh servis ulang membuat Andi mengerjakan dua mobil sekaligus. Seed diperbaiki (servis ulang dipegang Joko) dan langkah 4 memakai Hendra.
10. Tombol Ajukan Garansi masih muncul untuk pesanan yang sudah punya pesanan garansi. Sekarang disembunyikan dan ditolak server dengan pesan yang menyebut kode garansinya.
11. Kartu target masih menulis "hitung mundur mulai saat mobil datang" padahal mobil sudah datang. Sekarang hitung mundur langsung berjalan.
12. Pesan blokir dan garansi terlalu umum ("Booking diblokir sementara."); sekarang menyebut tanggal dan alasannya dalam satu baris.

Kasus nyata yang sengaja ditunda ada di `.docs/EXCEPTION_FLOW_DAN_UI.md`: mobil berganti pemilik (halaman Pelanggan hanya mengelola data akun sejak 4 November). Slot hari Minggu memang benar karena PMM buka setiap hari.

Catatan yang belum diubah: pesan validasi bawaan browser (misalnya alasan pembatalan kosong) mengikuti bahasa Chrome. Di Chrome berbahasa Inggris tertulis "Please fill out this field." Atur bahasa Chrome ke Indonesia sebelum demo.
