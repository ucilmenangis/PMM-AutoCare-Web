# Exception Flow dan Skala UI: pegangan menjawab dosen

Diperbarui 11 November 2026. Semua baris dicek ke kode (web `pmmauto-web`, aplikasi `pmmauto_mobile`). Setiap fitur baru menambah baris di sini dalam commit yang sama dengan fiturnya.

Status: `ditangani` (ada aturan dan test), `belum` (perlu keputusan ucil), `ditunda: alasan` (di luar lingkup, sudah disepakati).

## 1. Exception flow

### Booking dan antrean

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Slot sudah lewat, ditutup, atau penuh saat booking | Ditolak `SLOT_TIDAK_TERSEDIA` dengan alasan `tanggal_lewat`, `slot_ditutup`, atau `kuota_penuh`; aplikasi mengajak pilih jadwal lain | ditangani |
| Dua pelanggan merebut kuota terakhir bersamaan | Baris slot dikunci (`lockForUpdate`), hanya satu yang masuk. Kunci baris tidak berefek di SQLite, uji bersamaan dilakukan di MySQL | ditangani |
| Mobil yang sama dipesan lagi saat pesanan lama masih aktif | Ditolak `MOBIL_SEDANG_DIPESAN`, aplikasi memberi tombol ke pesanan aktif | ditangani |
| Admin tidak memproses pesanan `menunggu` sampai slotnya habis | `pesanan:kedaluwarsa` tiap 15 menit menolak otomatis dan mengembalikan kuota; tombol Terima juga menolak slot yang sudah lewat | ditangani |
| Pelanggan batal | Sejak 28 Nov boleh kapan saja sebelum mobil datang, seperti dealer resmi; kuota dan penugasan yang belum dimulai dilepas. Setelah datang ditolak `PESANAN_TIDAK_DAPAT_DIBATALKAN` | ditangani (`PesananBatalTest`) |
| Pelanggan tidak datang | Lewat toleransi 15 menit admin bisa Walk-in atau Tidak Datang. Bila tidak ada tindakan, `pesanan:kedatangan` membatalkan saat bengkel tutup (17.30) di hari slot, bukan saat slot berakhir, lalu mengirim Pesanan Hangus | ditangani (`PesananKedaluwarsaTest`) |
| Pelanggan datang terlambat | Jadikan Walk-in melepas slot, mengembalikan kuota dan mencatat kedatangan | ditangani (`KedatanganPelangganTest`) |
| Admin menandai tidak datang sebelum toleransi habis | Ditolak dengan jam batas toleransi | ditangani |
| Pelanggan belum tiba | Pengingat H-1 dan satu jam sebelumnya masing-masing sekali; bila baru diterima kurang dari satu jam sebelum slot, hanya pengingat satu jam | ditangani (`PesananKedaluwarsaTest`) |
| Tiga kali tidak datang dalam 30 hari | Booking aplikasi diblokir 30 hari; notifikasi blokir hanya dikirim saat blokir baru terbentuk; Maafkan atau Buka Blokir menghapus hitungan tanpa menghapus riwayat | ditangani |
| Mobil masih bermasalah | Alasan wajib, pesanan kembali dikerjakan dan jumlah servis ulang bertambah | ditangani (`PesananCrudTest`) |
| Mobil belum diambil | Pengingat hari pertama dan kedua; biaya diperbarui setiap jam setelah tiga hari, berhenti saat mobil oke; servis ulang tidak ditagih, putaran baru punya tiga hari dan biaya lama tetap ditambahkan | ditangani (`PesananCrudTest`) |
| Admin menekan Mulai Kerjakan atau Siap Dicek dua kali | Status diperiksa ulang dalam transaksi; riwayat dan notifikasi hanya dicatat sekali | ditangani (`PesananCrudTest`) |
| Garansi lewat 14 hari atau pesanan asal tidak berlaku | Ditolak `GARANSI_TIDAK_BERLAKU`; jasa garansi gratis dan sparepart tetap ditagih | ditangani (`PesananBookingTest`) |
| Garansi diajukan sebelum pesanan lunas | Tombol tidak tampil; server menolak "Garansi berlaku setelah pesanan lunas." | ditangani (`PesananBookingTest`) |
| Garansi hangus karena pelanggan tidak datang | Tidak mengunci pesanan asal; pelanggan boleh mengajukan lagi selama 14 hari sejak lunas belum habis | ditangani (`PesananBookingTest`) |
| Pelanggan diblokir mengajukan garansi | Boleh; booking biasa tetap ditolak `BOOKING_DIBLOKIR` | ditangani (`PesananBookingTest`) |
| Keluhan garansi ternyata beda atau rusak karena pemakaian | Admin menekan Bukan Garansi dengan alasan; jasa kembali menunggu persetujuan dengan harga normal | ditangani (`RevisiGaransiTest`) |
| Bukan Garansi diklik dua kali atau pada pesanan bukan garansi | Ditolak `BUKAN_GARANSI_SUDAH` atau `BUKAN_PESANAN_GARANSI` | ditangani |
| Garansi tanpa sparepart selesai | Otomatis lunas Rp 0 dengan metode Garansi; tombol Catat Pembayaran tidak tampil | ditangani (`RevisiGaransiTest`) |
| Metode Garansi dipilih manual | Tidak muncul di dropdown; server menolak validasi `id_metode` | ditangani (`RevisiGaransiTest`) |
| Admin menekan Siap Dicek tanpa mengisi tes | Ditolak 422 dan kolom yang kurang disebut; status tetap Dikerjakan | ditangani (`RevisiAkhirServisTest`) |
| Dua tes pada putaran yang sama | Unik per pesanan+putaran; permintaan kedua mendapat 422 | ditangani |
| Jasa ditambahkan setelah servis ulang | Otomatis Rp 0, disetujui, tanpa notifikasi persetujuan | ditangani (`RevisiAkhirServisTest`) |
| Kerusakan lain dipilih saat servis ulang | Jasa ditagih normal dan tetap menunggu persetujuan pelanggan | ditangani |
| Part ditanggung bengkel tanpa alasan | Ditolak validasi; alasan wajib 10–255 karakter | ditangani |
| Pelanggan berhenti sebelum pernah servis ulang | Tombol tidak tampil; server menolak `BERHENTI_TIDAK_BOLEH` | ditangani |
| Pelanggan dan admin menekan berhenti bersamaan | Baris dikunci; permintaan kedua ditolak karena status sudah berubah | ditangani |
| Pembayaran Selesai dengan Catatan tanpa centang tinjau | Ditolak validasi `tagihan_ditinjau` | ditangani |
| Garansi untuk Selesai dengan Catatan | Tombol disembunyikan dan server menolak `GARANSI_TIDAK_BERLAKU` | ditangani (`RevisiAkhirServisTest`) |
| Koneksi putus atau server lambat di aplikasi | Batas waktu 15 detik, pesan Indonesia lewat `pesanError()`, isian form tidak hilang | ditangani |
| Token habis | Error 401 membuat pengguna keluar otomatis (`jalankanDenganSesi`) | ditangani |
| Pelanggan baru menekan Pesan Servis sebelum punya mobil | Tombol lanjut nonaktif, kartu kendaraan memberi jalan pintas "Tambah kendaraan" | ditangani (dilihat di emulator 31 Okt) |
| Konfirmasi Pesanan ditekan berkali-kali (jaringan lambat) | Tombol berubah "Mengirim…" dan terkunci; tiga ketukan cepat menghasilkan satu pesanan | ditangani (dilihat di emulator 31 Okt) |
| Plat sudah terdaftar di akun pelanggan lain (salah ketik, atau mobil berganti pemilik) | Aplikasi menolak dengan "Plat ... sudah terdaftar di akun pelanggan lain. Periksa kembali plat nomornya." Plat milik akun sendiri ditolak dengan "sudah ada di Mobil Saya." | ditangani untuk salah ketik (`PelangganTest`, dilihat di emulator 4 Nov); mobil berganti pemilik `ditunda`: fitur pindah pemilik dihapus 4 Nov atas keputusan ucil, halaman Pelanggan hanya mengelola data akun |
| Booking di hari Minggu | Slot dibuat setiap hari termasuk Minggu (`slot:buat-otomatis`), karena PMM buka setiap hari (dikonfirmasi ucil 31 Okt) | sengaja |
| Pelanggan menekan kembali di form Pesan Servis | Bila jadwal atau keluhan sudah diisi, muncul "Keluar dari Pesan Servis?" ("Jadwal dan keluhan yang sudah diisi belum dikirim dan akan hilang.") dengan tombol "Lanjut mengisi" dan "Keluar", untuk tombol kembali di layar maupun tombol sistem. Tanpa isian langsung keluar. Tombol menyebut tindakan, bukan Ya atau Tidak, mengikuti Material Design | ditangani (`pesanan_form_bagian_test.dart`, dilihat di emulator 31 Okt) |
| Pelanggan lupa password | Default (`OTP_AKTIF=false`): "Lupa password?" mengarahkan ke admin bengkel. Admin mencocokkan nama dan no HP, lalu mengisi Password Baru di form Ubah Pelanggan (kosong berarti tidak diganti, minimal 8 karakter); semua sesi aplikasi lama dicabut. Saat `OTP_AKTIF=true`, pelanggan menyelesaikannya sendiri lewat kode email — lihat bagian Verifikasi OTP email | ditangani (`PelangganTest`, `login_screen_test.dart`, dilihat di browser dan emulator 4 Nov; jalur OTP: `VerifikasiOtpTest`, `GantiEmailOtpTest`) |
| Admin mengubah email pelanggan menjadi email akun lain, no HP berhuruf, atau nama bersimbol | Ditolak per kolom ("Email ini sudah dipakai akun lain."), data tidak berubah | ditangani (`PelangganTest`, dilihat di browser 4 Nov) |
| Admin menghapus akun pelanggan yang punya riwayat pesanan | Tombol Hapus nonaktif dengan keterangan jumlah riwayat; bila dikirim langsung, server menolak karena riwayat servis dan nota harus tetap ada | ditangani (`PelangganTest`, dilihat di browser 4 Nov) |
| Admin menghapus akun pelanggan tanpa pesanan | Konfirmasi dulu; akun, mobilnya, dan semua sesi aplikasi ikut terhapus; pelanggan harus mendaftar ulang | ditangani (`PelangganTest`, dilihat di browser 4 Nov) |
| Pemilik (hanya baca) membuka halaman Pelanggan | Tombol Ubah dan Hapus tidak tampil; request langsung 403 | ditangani (`PelangganTest`, dilihat di browser 4 Nov) |
| Admin atau pemilik masuk ke aplikasi | Ditolak "Akun ini hanya untuk panel web." tanpa token; sesi staf lama yang tersimpan di HP dibersihkan | ditangani (`AuthTest`, `auth_provider_test.dart`, dilihat di emulator 14 Nov) |
| Daftar akun: nomor HP berisi huruf, email sudah terdaftar | Huruf langsung dibuang saat diketik dan pesan "Nomor HP harus 10 sampai 13 angka."; email terdaftar ditolak per kolom | ditangani (dilihat di emulator 31 Okt) |

### Estimasi awal setelah mobil diperiksa

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Admin mencatat jasa atau sparepart saat pesanan diterima | Hanya setelah Mobil Datang dicatat (sejak 2 Des); estimasi menunggu persetujuan 24 jam dan tidak mengubah stok atau total | ditangani (`PersetujuanJasaTest`, `PersetujuanSparepartTest`) |
| Admin mencatat estimasi atau menekan Mulai Kerjakan sebelum Mobil Datang | Ditolak 422 "Catat kedatangan mobil dulu"; form estimasi dan tombol Mulai Kerjakan tampil nonaktif dengan keterangan satu baris. Dulu kedatangan diisi otomatis, padahal di bengkel pemeriksaan selalu setelah kendaraan diterima | ditangani (`KedatanganSebelumEstimasiTest`) |
| Pelanggan tidak menjawab estimasi | Pengingat sekali saat sisa 3 jam, lalu ditolak otomatis dan pesanan dibatalkan dengan keterangan "Mobil Anda bisa diambil di bengkel", tanpa biaya, kuota slot kembali | ditangani (`PersetujuanEstimasiAwalTest`) |
| Pelanggan menolak semua estimasi | Pesanan dibatalkan sistem, kuota kembali, tidak ada tagihan, notifikasi dan riwayat memuat alasannya | ditangani |
| Pelanggan menolak sebagian estimasi | Item ditolak tidak ditagihkan; pesanan tetap diterima dan mekanik mengerjakan item yang disetujui | ditangani |
| Pelanggan menolak tanpa menulis alasan | Boleh; `alasan_pelanggan` kosong dan panel hanya menampilkan label ditolak | ditangani |
| Alasan penolakan berisi simbol atau lebih dari 255 karakter | Ditolak 422 dengan pesan validasi Indonesia | ditangani |
| Admin menekan Mulai Kerjakan saat masih ada item menunggu | Ditolak 422 dengan jumlah item yang menunggu | ditangani (`MulaiKerjakanGerbangTest`) |
| Admin menekan Mulai Kerjakan tanpa satu pun item disetujui | Ditolak 422; admin harus mencatat estimasi dan menunggu persetujuan | ditangani |
| Pelanggan menjawab setelah 24 jam | Langsung ditolak otomatis (`PERSETUJUAN_KEDALUWARSA`), pesanan dibatalkan | ditangani |
| Pelanggan lain atau pemilik menjawab | 403 `FORBIDDEN` | ditangani |
| Pesanan diterima tanpa item sama sekali | Tidak dibatalkan scheduler; Mulai Kerjakan tetap diblokir sampai admin mencatat estimasi | ditangani (keputusan ucil 14 Nov) |

### Jasa dan sparepart tambahan saat dikerjakan

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Pelanggan tidak menjawab persetujuan tambahan | Sejak 27 Nov tidak ada batas jawab: pengingat sekali setelah 60 menit, item tetap menunggu, tombol di aplikasi tetap ada. Admin menelepon lalu mencatat jawaban di web | ditangani (`PersetujuanJasaTest`, `PersetujuanSparepartTest`) |
| Pelanggan menjawab lewat telepon atau tidak bisa dihubungi | Admin "Catat jawaban dari telepon": Disetujui, atau Ditolak dengan alasan wajib. Label "lewat telepon" di web dan aplikasi, notifikasi ke pelanggan | ditangani (dilihat di browser dan emulator 27 Nov) |
| Item ditolak (otomatis untuk estimasi, atau lewat telepon) | Aplikasi tetap menulis satu baris di rincian, misalnya "Busi Iridium tidak dijawab, otomatis ditolak." Sebelumnya item hilang tanpa jejak | ditangani (`pesanan_detail_bagian_test.dart`) |
| Stok habis sebelum pelanggan setuju | Ditolak `STOK_TIDAK_CUKUP`, total tidak berubah | ditangani |
| Pelanggan menekan dua kali atau berubah pikiran | Jawaban kedua ditolak `PERSETUJUAN_SUDAH_DIPUTUSKAN` | ditangani |
| Admin ingin menyelesaikan pesanan saat masih ada yang menunggu | Ditolak dengan pesan untuk menunggu atau membatalkan baris itu | ditangani |
| Admin salah catat sparepart | Tombol Batal per baris; stok dikembalikan hanya bila sudah sempat berkurang | ditangani |
| Jumlah tidak wajar | Maksimal 50 per pencatatan | ditangani |
| Admin mencatat sparepart tambahan tanpa alasan | Ditolak server dengan pesan per kolom, walau atribut `required` di browser dihapus; pelanggan selalu tahu kenapa sparepart perlu diganti (`PersetujuanSparepartTest`, dilihat di browser 9 Nov) | ditangani |
| Sparepart sudah diputuskan saat layar persetujuan dibuka (tautan lama, dua HP) | Layar 08 menampilkan "Sparepart ini sudah diputuskan" tanpa tombol Tolak dan Setuju | ditangani |
| Admin menambah jasa saat pesanan dikerjakan | Jasa wajib dengan alasan, masuk sebagai "Menunggu persetujuan", tidak masuk total sampai disetujui; jasa yang sudah ada di pesanan tidak bisa dipilih lagi | ditangani (`PersetujuanJasaTest`, dilihat di browser 11 Nov) |
| Jasa tambahan ditolak pelanggan | Tidak dikerjakan, tidak ditagihkan, tidak muncul di nota | ditangani (dilihat di emulator 11 Nov) |
| Pelanggan tidak membuka aplikasi | Notifikasi hanya lewat polling (belum push). Item tambahan ditahan, admin menelepon lalu mencatat jawaban di web, jadi pesanan tidak macet | ditangani dengan jalur telepon; push notification di luar lingkup |

### Mekanik

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Lebih dari 3 mekanik dipilih | Ditolak server, kotak centang terkunci setelah 2 pembantu | ditangani |
| Mekanik sudah memegang mobil lain di slot yang sama | Ditolak, pesan menyebut nama dan kode pesanan | ditangani |
| Anggota tim masih mengerjakan mobil lain saat Mulai Kerjakan | Ditolak; pesan untuk penanggung jawab tidak menyarankan "lepas" | ditangani |
| Penanggung jawab sakit di tengah jalan | Ganti Penanggung Jawab: yang baru wajib bebas bentrok, yang lama dilepas; riwayat kerja tersimpan bila sudah mulai | ditangani |
| Pembantu dibutuhkan di mobil lain | Bisa dilepas selama `diterima` atau `dikerjakan` | ditangani |
| Mekanik dinonaktifkan atau dihapus saat bertugas | Ditolak sampai tugasnya selesai | ditangani |
| Dua admin menugaskan mekanik yang sama bersamaan | Baris mekanik dikunci saat penugasan | ditangani |
| Mekanik yang keahliannya tidak sesuai layanan ditugaskan | Diizinkan; modal terima memberi tanda "Cocok" pada mekanik yang keahliannya sama dengan kategori layanan pesanan (perawatan rutin tidak dihitung), hanya penanda | sengaja (`MekanikMultiKeahlianTest`, dilihat di browser 1 Nov) |

### Deadline, pembayaran, data master, peran

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Target selesai di masa lalu atau lebih dari 30 hari | Ditolak `DEADLINE_INVALID` | ditangani |
| Dua admin mengubah deadline bersamaan | Versi basi ditolak `DEADLINE_CONFLICT`, admin diminta muat ulang | ditangani |
| Servis lewat target | Peringatan dan overdue lewat `deadline:pantau`, tanpa mengubah status pesanan | ditangani |
| Pesanan diterima untuk jadwal besok atau lusa | Target dihitung dari jam mulai slot, bukan dari saat admin menekan Terima; dulu target bisa jatuh hari ini sehingga pesanan "lewat target" sebelum mobil datang. Pratinjau di modal terima memakai aturan yang sama. Aplikasi tidak menampilkan hitung mundur sebelum mobil datang, hanya jam perkiraan selesai dan "Hitung mundur mulai saat mobil datang" | ditangani (`DeadlineSaatTerimaTest`, `pesanan_detail_bagian_test.dart`, dilihat di browser dan emulator 31 Okt) |
| Nota pesanan walk-in atau mobil dikerjakan di luar jadwal | Tanggal servis di nota adalah tanggal selesai (`waktu_selesai`), bukan jadwal slot; dulu walk-in tertulis "Belum tersedia" | ditangani (`PembayaranTest`, `nota_model_test.dart`) |
| Pelanggan menambah atau menghapus mobil | Jumlah mobil di beranda ikut berubah tanpa tarik ulang; dulu tetap angka lama | ditangani (`mobil_provider_test.dart`) |
| Beranda gagal dimuat (server mati, internet putus) | "Beranda belum dapat dimuat" dengan tombol Coba lagi, sama dengan layar lain; dulu hanya bisa tarik ulang | ditangani (dilihat di emulator 31 Okt) |
| Pesan validasi atau petunjuk kolom yang panjang | Tampil sampai 3 baris; dulu terpotong menjadi "angk…" sehingga pelanggan tidak tahu karakter yang dilarang | ditangani (tema aplikasi, dilihat di emulator 31 Okt) |
| Pembayaran dicatat dua kali | Ditolak `PEMBAYARAN_LUNAS` | ditangani |
| Bayar sebagian atau uang muka | Tidak didukung, hanya lunas penuh | ditunda: di luar lingkup |
| Admin salah pilih metode bayar setelah lunas | Batalkan Pembayaran dengan alasan wajib, status kembali Belum dibayar, lalu catat ulang. Metode, jumlah, waktu, pencatat, dan alasan lama tersimpan di riwayat (`pembayaran_dibatalkan`), mengikuti praktik void di POS | ditangani (`PembayaranTest`) |
| Mobil yang punya riwayat dihapus | Ditolak `MOBIL_PUNYA_RIWAYAT` agar riwayat tidak ikut terhapus | ditangani |
| Plat diubah saat pesanan aktif | Ditolak `MOBIL_SEDANG_DIPESAN` | ditangani |
| Sparepart yang sudah dipakai dihapus | Ditolak, nota lama tetap utuh | ditangani |
| Pemilik (read-only) mengubah data | 403, tombol ubah disembunyikan | ditangani |
| Input berisi simbol atau skrip | Ditolak validasi dengan pesan per kolom | ditangani |
| Laporan: filter tanggal tidak valid, masa depan, atau lebih dari 366 hari | Pesan tampil di halaman yang sama dengan periode bawaan, tanpa redirect (dulu bisa redirect loop saat dibuka ulang); 366 hari tepat diterima, sama dengan API | ditangani (`LaporanTest`, `ReportTest`) |
| Laporan: pesanan selesai tapi belum dibayar | Bukan pendapatan; pendapatan hanya dari pembayaran lunas pada tanggal bayarnya | ditangani (`LaporanTest`, `ReportTest`) |
| Laporan: satu mobil dikerjakan tim 2 sampai 3 mekanik | Dihitung satu pesanan mulai dikerjakan | ditangani (`LaporanTest`, `ReportTest`) |
| Grafik laporan: periode kosong | Grafik diganti pesan satu baris | ditangani (`GrafikLaporanTest`) |
| Laporan PDF: admin membuka halaman atau unduhan | 403 "Hanya pemilik bengkel yang boleh membuka laporan."; menu Laporan tidak tampil untuk admin | ditangani (`LaporanPdfTest`, `TampilanPerRoleTest`) |
| Laporan PDF: rentang tidak valid atau lebih dari 5 bulan | Kembali ke halaman laporan dengan pesan yang sama; tidak ada file yang terbit | ditangani (`LaporanPdfTest`) |
| Laporan PDF: periode tanpa data | PDF tetap terbit; tiap bagian menampilkan baris "Belum ada data pada periode ini." | ditangani (`LaporanPdfTest`) |
| Grafik pendapatan: biaya di luar jasa dan sparepart | Selisih pembayaran ditampilkan sebagai biaya lainnya agar jumlah sama dengan kartu | ditangani |
| Admin mengubah harga layanan | Pesanan lama tetap memakai harga saat dipesan | ditangani (`LayananTest`) |
| Admin menghapus layanan yang sudah pernah dipesan | Ditolak; layanan bisa dinonaktifkan supaya tidak ditawarkan lagi | ditangani (`LayananTest`, dilihat di browser 11 Nov) |
| Nama layanan sama beda huruf atau spasi ("SERVIS  rem") | Ditolak dengan pesan "Nama ini sudah terdaftar" | ditangani |
| Pelanggan memesan layanan yang dinonaktifkan | Tidak muncul di aplikasi; request langsung ditolak 422 | ditangani (`LayananTest`) |
| Pelanggan mengubah plat setelah servis selesai | Nota dan riwayat lama tetap menampilkan plat saat servis (salinan di pesanan) | ditangani (`MobilTest`) |
| Token aplikasi tidak dipakai lama | Token berlaku 30 hari, lalu aplikasi meminta login ulang | ditangani (`AuthTest`) |
| Sidebar Filter Status di halaman detail dan buat pesanan | Dulu selalu tertulis 0; sekarang dihitung dari data | ditangani (`PesananCrudTest`) |
| Pesanan diterima belum punya layanan | Mulai Kerjakan ditolak sampai admin mencatat estimasi dan pelanggan menyetujui minimal satu item (keputusan ucil 14 Nov) | ditangani (`PesananCrudTest`, `MulaiKerjakanGerbangTest`) |
| Pelanggan tidak tahu pesanannya sudah sampai mana | Pelacak 5 langkah di Pesan Servis, Konfirmasi, dan Detail Pesanan (aplikasi) serta detail pesanan web; ditolak/dibatalkan berhenti di langkahnya dengan alasan | ditangani (`pelacak_pesanan_test.dart`, `PelacakPesananTest`, dilihat 13 Nov) |
| Booking gagal (mobil masih punya pesanan aktif) saat tombol menempel | Pesan gagal tampil di panel tombol, terlihat tanpa menggulir; tombol nonaktif | ditangani (`pesanan_konfirmasi_screen_test.dart`, dilihat di emulator 13 Nov) |
| Lanjutkan ke Konfirmasi ditekan sebelum memilih jam | Snackbar "Pilih jam kedatangan dulu." (sebelumnya tombol diam saja) | ditangani (dilihat di emulator 13 Nov) |
| Admin menandai Selesai tanpa jasa maupun sparepart yang disetujui | Ditolak "tagihannya kosong"; sparepart saja (misalnya ganti aki) cukup | ditangani (`PesananCrudTest`, dilihat di browser 13 Nov) |

### Verifikasi OTP email (`OTP_AKTIF`, default mati)

| Skenario | Perilaku sistem | Status |
|---|---|---|
| Daftar akun baru | 201 `status: menunggu_verifikasi` tanpa token; kode 6 angka dikirim ke email, berlaku 10 menit | ditangani (`VerifikasiOtpTest`) |
| Login sebelum verifikasi | 403 `EMAIL_BELUM_VERIFIKASI` + email akun, tanpa token | ditangani (`VerifikasiOtpTest`) |
| Kode salah | 422 `OTP_SALAH` + `sisa_percobaan`; kode hangus pada percobaan ke-5 | ditangani (`VerifikasiOtpTest`) |
| Kode kedaluwarsa / terpakai | 422 `OTP_KEDALUWARSA` / `OTP_TERPAKAI`; minta kirim ulang | ditangani (`VerifikasiOtpTest`) |
| Minta kode sebelum 60 detik | 429 `OTP_TUNGGU` + `tunggu_detik` | ditangani (`VerifikasiOtpTest`) |
| Lupa password email tak terdaftar | 200 netral, tidak ada email keluar | ditangani (`VerifikasiOtpTest`) |
| Reset password berhasil | Semua token Sanctum akun dicabut; login ulang dengan password baru | ditangani (`VerifikasiOtpTest`) |
| Ganti email di Profil | Email lama tetap dipakai; alamat baru ditahan di `email_baru`; wajib `password_saat_ini` | ditangani (`GantiEmailOtpTest`) |
| Email baru milik akun lain (termasuk yang sedang menunggu) | 422 `EMAIL_SUDAH_DIPAKAI`, data tidak berubah | ditangani (`GantiEmailOtpTest`) |
| Verifikasi email baru berhasil | `tb_user.email` berganti, `email_baru` kosong, token tetap aktif, alamat lama menerima pemberitahuan | ditangani (`GantiEmailOtpTest`) |
| Spam register dengan email acak | Batas 3 kirim/jam/IP, cooldown daftar 10 menit/IP, kuota harian 400 → 429; register ditolak tidak membuat akun | ditangani (`VerifikasiOtpTest`) |
| SMTP gagal | Kode dibatalkan, 503 `OTP_GAGAL_KIRIM`, kegagalan dicatat di log | ditangani (`KodeVerifikasiService`) |
| Flag mati | Perilaku lama; endpoint OTP membalas 404 `FITUR_NONAKTIF` | ditangani (`VerifikasiOtpTest`) |

### Titik tunggu: kalau semua orang diam, siapa yang tahu?

Ditambah 28 November setelah tombol persetujuan "hilang" dan dua keadaan ditemukan tanpa pengingat. Setiap status yang menunggu seseorang wajib punya satu baris di sini; fitur baru yang menambah status atau penantian menambah barisnya dalam commit yang sama.

| Status, menunggu | Yang harus bertindak | Batas otomatis | Kalau semua diam |
|---|---|---|---|
| Menunggu, admin belum memproses | Admin | Slot lewat: ditolak sistem | Kuota kembali, pelanggan diberi tahu |
| Diterima, mobil belum datang | Pelanggan | Bengkel tutup di hari slot: hangus | Pengingat H-1 dan 1 jam; panel "Mobil belum ditandai datang" |
| Diterima, mobil datang, estimasi belum dicatat | Admin | Tidak ada | Panel "Mobil sudah datang, estimasi belum dicatat" setelah 1 jam |
| Diterima, estimasi belum dijawab | Pelanggan | 1 hari: dibatalkan sistem | Pengingat sisa 3 jam; panel "Estimasi belum dijawab"; admin bisa catat jawaban telepon |
| Dikerjakan, tambahan belum dijawab | Pelanggan, atau admin lewat telepon | Tidak ada | Pengingat 1 jam; panel "Tambahan belum dijawab pelanggan" setelah 1 jam |
| Dikerjakan, lewat target | Admin | Tidak ada | Panel "Lewat target selesai" |
| Siap Dicek, belum diambil | Pelanggan | 3 hari, lalu biaya penitipan per hari | Pengingat hari 1 dan 2; panel "Mobil siap dicek belum diambil" |
| Selesai, belum dibayar | Pelanggan dan admin | Tidak ada | Panel "Selesai belum dibayar" |

## 2. Skala UI

| Komponen | Jumlah data realistis | Pilihan UI | Alasan untuk dosen |
|---|---|---|---|
| Kedatangan di dashboard | Lima pesanan terlama yang menunggu kedatangan | Daftar ringkas dan tautan detail | Aksi cepat tanpa daftar panjang |
| Status tidak datang pelanggan | Pelanggan terus bertambah | Label dan aksi di tabel 15 per halaman | Pencarian dan pagination tetap dipakai |
| Keputusan pemeriksaan | Dua tindakan per pesanan | Tombol dan isian alasan | Pilihan tetap dan singkat |
| Biaya inap | Satu baris per pesanan | Label hari terlambat dan baris biaya | Nominal terlihat tanpa daftar tambahan |
| Pengajuan garansi | Satu pesanan asal dan slot | Form pesanan dengan pelanggan tetap | Pilihan slot memakai alur yang sudah ada |
| Pilih pelanggan (buat pesanan, web) | Ratusan, terus bertambah | Dropdown dengan kotak cari | Dicari dengan nama, no HP, atau plat, tanpa scroll |
| Pilih sparepart (catat pemakaian, web) | Puluhan sampai ratusan | Dropdown dengan kotak cari, menampilkan harga dan stok | Pola sama dengan pilih pelanggan |
| Master sparepart (web) | Puluhan sampai ratusan | Kotak cari dan 15 per halaman | Ringkasan stok tetap dihitung dari seluruh data |
| Master layanan (web) | Belasan, bisa bertambah | Kotak cari dan 15 per halaman | Pola sama dengan master sparepart |
| Pilih jasa tambahan (detail pesanan, web) | Belasan, bisa bertambah | Dropdown dengan kotak cari | Pola sama dengan pilih sparepart |
| Daftar pesanan (web) | Terus bertambah | Filter status, cari, 15 per halaman | Data paling cepat tumbuh |
| Antrean dashboard (web) | Puluhan per hari | 5 per halaman | Dashboard tetap ringkas |
| Pilih slot (buat pesanan, web) | Sekitar 5 per hari, dibuka untuk hari berjalan | Select dikelompokkan per tanggal | Jumlahnya kecil dan terbatas oleh jadwal harian |
| Daftar pelanggan (web) | Ratusan, terus bertambah | Cari nama, HP, email, atau plat; 15 per halaman | Sama dengan daftar pesanan dan sparepart |
| Pilih mekanik dan pembantu (web) | 2 sampai 6 orang | Select dan kotak centang | Bengkel kecil, semua pilihan terlihat sekaligus |
| Master mekanik (web) | 2 sampai 6 orang | Tabel tanpa halaman | Tidak tumbuh berarti |
| Metode bayar (web) | 2 | Select | Tetap |
| Riwayat pesanan (aplikasi) | Terus bertambah | 10 per halaman, "Muat pesanan lainnya", filter status | Tidak memuat semua sekaligus |
| Rincian harian laporan (web) | Sampai 366 hari | Hanya hari yang ada aktivitas, keadaan kosong bila tidak ada | Setahun tanpa transaksi tidak menjadi 366 baris berisi nol |
| PDF laporan (web) | Maksimal 5 bulan kalender | A4 portrait, 5–6 kolom per tabel, maksimal 10 sparepart dan 20 stok kritis | Landscape membuat tabel melebar dan sulit dibaca |
| Grafik laporan (web) | Sampai 366 hari, sparepart bertambah | Lebih dari 62 hari dikelompokkan per 7 hari; maksimal 5 sparepart | Batang tetap terbaca |
| Notifikasi (aplikasi) | Terus bertambah | 15 per halaman | Sama |
| Mobil saya (aplikasi) | 1 sampai 3 | Daftar biasa | Milik satu pelanggan |
| Kolom kode OTP (aplikasi) | 6 angka | Kotak angka terpisah, fokus otomatis | Enam kotak mencegah salah ketik |
| Kirim ulang kode | 1 tombol | Nonaktif dengan hitungan 60 detik | Mencegah spam dan menjelaskan jeda |
| Status email baru (Profil) | 1 alamat menunggu | Label "Menunggu verifikasi email baru" + tombol Masukkan kode / Batalkan | Satu alamat per akun, aksi jelas |
| Riwayat kirim OTP (web admin) | 5-20/hari normal, 400+ saat serangan | Tidak dibuat layar baru; kuota tercatat di log | Belum dibutuhkan, log cukup |

Setiap daftar di atas punya keadaan kosong, gagal muat, dan sedang memuat.

## 3. Bukti visual terakhir

| Jalur | Dilihat di | Hasil |
|---|---|---|
| Alur bengkel 2–6 | Browser admin, SQLite demo, 16 Nov | Mobil Datang dan Maafkan tercatat; Buka Blokir menghapus label blokir; label 2x tidak datang dan Diblokir sampai terlihat. |
| Judul estimasi dan klik ganda Siap Dicek | Browser admin, SQLite terisolasi, 16 Nov | Diterima menampilkan Catat Estimasi Jasa dan Sparepart; Dikerjakan menampilkan Tambahan. Klik ganda konfirmasi Siap Dicek menghasilkan satu riwayat baru dan satu notifikasi. |
| Pemeriksaan dan biaya inap | Browser admin, SQLite demo, 16 Nov | Siap Dicek menolak item menunggu lalu berhasil; alasan wajib, servis ulang kembali Dikerjakan, Mobil Sudah Oke menjadi Selesai. Pelacak enam langkah dan biaya inap 2 hari Rp 100.000 terlihat. |
| Garansi dan peran | Browser, SQLite demo, 16 Nov | Buat Garansi memakai form jadwal dan membuat pesanan berlabel Garansi dari; label tampil juga di daftar dan rincian biaya. Pemilik tidak melihat aksi pelanggan. |
| Cari sparepart "busi" saat catat pemakaian | Browser | Hanya Busi Iridium muncul, dengan harga dan stok |
| Batas jawab sparepart | Browser dan emulator | Admin: "Otomatis ditolak pukul 16:17 WIB"; aplikasi: "Jawab sebelum 16.17" |
| Setujui setelah batas | Emulator | Pesan kedaluwarsa, kartu hilang, database `ditolak_otomatis` |
| Scheduler pengingat lalu tolak | Command dan browser | Pengingat sekali, putaran kedua tidak mengirim ulang, lalu label "Ditolak otomatis"; total tidak berubah |
| Cari dan halaman master sparepart | Browser | Cari "filter" menampilkan 2 baris; kata tak dikenal menampilkan "tidak ditemukan"; halaman 2 dari 26 data |
| Ganti penanggung jawab | Browser | Dialog konfirmasi, lalu Joko menjadi penanggung jawab |
| Panel "Pelanggan belum datang?" lalu Jadikan Walk-in | Browser dan emulator | Kuota 2 menjadi 1, slot pesanan kosong; riwayat web dan aplikasi berjudul "Pesanan Diubah"; aplikasi menulis jadwal "Antrean langsung" |
| Tidak Datang | Browser dan emulator | Dialog konfirmasi, status Dibatalkan, kuota 0/4, mekanik dihapus; aplikasi menulis "Tidak ada biaya" dan notifikasi menyebut jadwalnya |
| Batalkan pembayaran | Browser | Alasan bersimbol ditolak dengan pesan jelas, isian tidak hilang; alasan benar mengembalikan "Belum dibayar"; catat ulang Transfer Bank BRI; riwayat "Pembayaran Dibatalkan" |
| Pemilik di pesanan lunas | Browser | Status Lunas terlihat, kontrol pembatalan tidak ada |
| Timeline pembatalan pembayaran di aplikasi pelanggan | Browser dan emulator, APK rilis, 15 Nov | Admin membatalkan pembayaran Budi di web dengan alasan; aplikasi menampilkan baris "Pembayaran Dibatalkan" berisi alasannya, pelacak kembali ke langkah 4 "Silakan bayar di kasir bengkel". Database demo di-seed ulang setelahnya |
| Laporan pemilik (web), hasil merge branch Alif | Browser, akun pemilik dan admin | Kartu konsisten (4 pesanan mulai dikerjakan, 3 selesai), pendapatan pada tanggal bayar, 6 baris hari beraktivitas, keadaan kosong, 367 hari ditolak dua kali berturut tanpa loop, 366 hari diterima |
| Unduh PDF laporan sebagai pemilik; admin membuka URL laporan | PDF viewer dan browser | [not verified] |
| Admin dan pemilik masuk ke aplikasi | Emulator, APK rilis, 14 Nov | Keduanya ditolak "Akun ini hanya untuk panel web." tanpa token baru; Budi tetap masuk ke Beranda. Laporan pemilik di aplikasi dihapus, laporan cukup di web |
| Alur pelanggan lengkap dengan APK rilis (akun baru Dewi) | Emulator dan browser, database demo, 31 Okt | Daftar, tambah mobil (`n1234xy` jadi `N 1234 XY`, plat orang lain ditolak), booking besok 08:30 (slot penuh dan ditutup tidak muncul), E9, diterima dengan Bayu, setujui Busi (total Rp 350.000 jadi Rp 425.000, stok 30 jadi 29), tolak Filter Udara, jawaban terlambat untuk Kampas ditolak otomatis, nota Lunas Tunai, E11, E16 (kuota kembali), server mati di beranda dan daftar pesanan, password salah |
| Target selesai pesanan untuk Senin 08:30 | Browser dan emulator, 31 Okt | Modal terima: "Perkiraan selesai: Senin, 2 Nov, 09:15 WIB (dihitung dari jam kedatangan mobil)"; database 2 Nov 09:15; aplikasi: "Selesai sekitar pukul 09:15 WIB 2 November", "Hitung mundur mulai saat mobil datang" tanpa angka 44 jam |
| Perbaikan tampilan aplikasi | Emulator, 31 Okt | Nota menulis tanggal selesai 31 Oktober; pesan keluhan bersimbol tampil utuh dua baris; petunjuk plat utuh; beranda 2 lalu 1 mobil tanpa tarik ulang; beranda gagal muat punya Coba lagi yang memulihkan |
| Halaman Pelanggan (ubah dan hapus akun) | Browser, 4 Nov | Daftar 7 pelanggan dengan mobilnya tanpa tombol aksi mobil; ubah Rian ke email Budi ditolak "Email ini sudah dipakai akun lain."; ubah no HP dan alamat tersimpan di `tb_user` dan `tb_pelanggan`; Hapus Budi nonaktif "Sudah punya 15 riwayat pesanan"; hapus akun uji tanpa pesanan lewat konfirmasi, akun dan tokennya hilang; akun pemilik: 0 tombol Ubah atau Hapus |
| Lupa password lewat admin | Browser dan emulator, 4 Nov | Admin mengisi Password Baru untuk akun uji: 6 karakter ditolak browser, 11 karakter tersimpan dengan pesan "Password baru berlaku"; token lama 401; di aplikasi dialog "Lupa password?" mengarahkan ke admin, password lama "Email atau password salah", password baru masuk ke Beranda |
| Plat akun lain | Emulator, APK rilis, 4 Nov | Rian menambah N 4321 EF milik Siti, ditolak "Plat N 4321 EF sudah terdaftar di akun pelanggan lain. Periksa kembali plat nomornya." utuh dua baris |
| Dialog keluar form Pesan Servis | Emulator, 31 Okt | Tanpa isian langsung keluar, dengan keluhan memunculkan dialog dari tombol layar dan tombol sistem; "Lanjut mengisi" mempertahankan isian, "Keluar" kembali ke beranda |
| Layar persetujuan (desain 08) | Emulator dan browser, 9 Nov | Admin catat Busi dengan alasan; detail di aplikasi menampilkan kartu kuning dan tombol "Lihat dan putuskan"; layar 08 menampilkan pemeriksa, alasan, batas jawab, estimasi Rp 535.000 + Rp 75.000 = Rp 610.000; Setuju kembali ke detail dengan pesan "disetujui", total 610.000, stok 30 jadi 29 |
| Nota (desain 09) dan unduh PDF | Emulator, APK rilis, 9 Nov | Satu kartu nota: logo, Lunas, kode, pelanggan, mobil, mekanik, waktu selesai, rincian, total, kotak Dibayar dan Metode. Unduh Nota PDF membuka lembar bagikan `nota-PMM-20260918-001.pdf`; pratinjau cetak isinya sama dengan layar |
| Menu Layanan | Browser, 11 Nov | Tambah dengan harga Rp 500 ditolak browser; tersimpan dengan spasi dirapikan; "SERVIS AC" ditolak sebagai nama ganda; ubah, nonaktifkan, hapus lewat tombol; halaman 2 dari 28 layanan dan 26 sparepart (data sementara, sudah dihapus) |
| Jasa tambahan dan persetujuan | Browser dan emulator, APK rilis, 11 Nov | Alasan kosong ditolak server; Spooring masuk "Menunggu persetujuan", total tetap Rp 535.000; kartu aplikasi menampilkan jasa dan sparepart sekaligus; Setuju jasa menaikkan total jadi Rp 785.000; Tolak sparepart dan jasa tidak mengubah total |
| Pelacak pesanan | Emulator (APK rilis) dan browser, DB demo, 13 Nov | Web: 7 pesanan (menunggu, diterima, dikerjakan dengan tambahan, selesai belum bayar, lunas, ditolak, dibatalkan) sesuai keterangan. Aplikasi: Dewi booking Sabtu 08.30, detail langkah 1 "Menunggu verifikasi bengkel"; admin menerima di web, tarik ulang jadi langkah 2 "Datang sesuai jadwal: Sabtu, 14 Nov, 08.30"; Budi: Lunas 5/5 dan Dibatalkan di langkah 2 |
| Beranda desain 03 | Emulator, APK rilis, DB demo, 14 Nov | Siti (dikerjakan): langkah 3 dari 5, "Terakhir: Melewati Deadline, 13 Nov, 15.55"; Budi (diterima): langkah 2, "Terakhir: Deadline Dijadwalkan Ulang", satu baris; akun baru: "Tidak ada servis yang sedang berjalan.", 0 mobil, "Belum ada riwayat servis."; server mati: "Tidak bisa terhubung ke server." satu baris dengan Coba lagi; Lihat progres membuka detail; bar navigasi baru juga dilihat di tab Pesanan |
| Font tanpa internet | Emulator, APK rilis, 15 Nov | Awalnya pemasangan baru tanpa internet memakai Roboto. Sudah diperbaiki: font dibawa di dalam APK; pemasangan baru dengan internet mati langsung memakai Plus Jakarta Sans di layar Masuk, Beranda, dan detail pesanan |
| Ikon status di daftar pesanan | Emulator, APK rilis, 15 Nov | Keenam status (Menunggu, Diterima, Dikerjakan, Selesai, Ditolak, Dibatalkan) tampil dengan ikon garis baru, tidak ada yang hilang atau terpotong |
| Token aplikasi kedaluwarsa | Emulator, APK rilis, 15 Nov | Token Budi dimundurkan 31 hari di database, lalu beranda ditarik: aplikasi kembali ke layar Masuk |
| Plat disalin ke pesanan | Emulator, APK rilis, 15 Nov | Plat mobil Budi diubah di database: nota pesanan selesai tetap N 1234 AB, detail pesanan yang masih menunggu ikut N 9876 ZZ. Data dikembalikan |
| Garansi penuh | Emulator (APK rilis) dan browser, DB demo lokal, 28 Nov | Agus ajukan garansi dari PMM-20261125-002 (form "Jasa gratis", konfirmasi, Booking Berhasil). Web: terima (Andi ditolak karena memegang pesanan lain di jam sama, diganti Hendra), Mobil Datang, Bukan Garansi (alasan 6 karakter ditolak), aplikasi menulis "Bukan garansi: alasan", jasa Rp 350.000 dan Filter Udara Rp 95.000 disetujui, Siap Dicek dengan form tes, Mobil sudah oke, bayar tunai Rp 445.000, nota dan daftar berlabel Garansi. Garansi murni: jasa Rp 0, otomatis lunas metode Garansi, nota Rp 0. Garansi hangus (tidak datang) tidak mengunci; Agus diblokir 3x tetap bisa ajukan garansi lagi; garansi kedua dan garansi atas garansi ditolak dengan pesan satu baris. Kartu garansi sekarang menulis alasannya, misalnya "Garansi untuk pesanan ini sudah diajukan (PMM-20261129-004)." Gambar di `~/dev/pmmauto/garansi-cek/` |
