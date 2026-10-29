# Claude Handoff: pmmauto-web

Diperbarui 29 Oktober 2026. Dicek langsung ke kode.

## Keadaan

- Branch kerja: `main`, commit langsung ke `main`. Push dilakukan ucil sendiri.
- Test: `php artisan test --compact` lulus 401 test (SQLite in-memory).
- Aplikasi mobile ada di `../pmmauto_mobile`, handoff-nya di `HANDOFF.md` repo itu.

## Baca dulu

1. `AGENTS.md`
2. `.docs/TUGAS_LANJUTAN.md` (yang sudah dan belum dikerjakan)
3. `.docs/backend/konsep_api.md` dan `API.md` (kontrak API)
4. `.docs/status_implementasi.md`

## Perubahan 29 Oktober 2026

- `GET /api/v1/pesanan?status=a,b` menerima beberapa status dipisah koma.
- `DELETE /api/v1/mobil/{id}` hanya untuk mobil tanpa pesanan sama sekali (`MOBIL_PUNYA_RIWAYAT`), karena FK `tb_pesanan.id_mobil` memakai cascade delete.
- Plat mobil tidak bisa diubah selama ada pesanan aktif (`MOBIL_SEDANG_DIPESAN`).
- Tim mekanik: satu mobil 1 sampai 3 mekanik (`Pengerjaan::MEKANIK_PER_MOBIL_MAKS`), satu penanggung jawab dan maksimal dua pembantu (kolom `tb_pengerjaan.peran`). Aturan di `PenugasanMekanikService`: mekanik tidak boleh memegang dua mobil di slot yang sama; walk-in dan "Mulai Kerjakan" ditolak bila anggota tim sedang mengerjakan mobil lain. Pembantu bisa ditambah atau dilepas selama pesanan diterima atau dikerjakan (`dilepas_at`); penanggung jawab tidak bisa dilepas. Menggantikan aturan lama "satu mekanik satu pesanan aktif".
- Sejak merge Alif (Oktober 2026): validasi panel admin ditulis langsung di controller dengan `$request->validate()`, tidak ada lagi Form Request di `app/Http/Requests/Admin`. Aksi status pesanan (terima, tolak, kerjakan, selesai, reschedule) ada di `PesananStatusController`.
- Sparepart yang dicatat saat pesanan `dikerjakan` berstatus `menunggu` (kolom `tb_detail_sparepart.status_persetujuan`). Stok dan total baru berubah setelah pelanggan setujui lewat `POST /api/v1/pesanan/{id}/sparepart/{detail}/setujui`. Pesanan tidak bisa diselesaikan selama ada yang menunggu.
- Pembayaran dicatat admin di detail pesanan selesai (`POST /admin/pesanan/{id}/pembayaran`), selalu lunas sebesar `total_biaya`. Nota dan detail API mengirim `pembayaran`.
- Target deadline maksimal 30 hari ke depan; pemakaian sparepart maksimal 50 per pencatatan.

## Migration

`2026_10_29_010313_add_status_persetujuan_to_tb_detail_sparepart_table` bersifat additive: baris lama otomatis `disetujui`. Di server: backup, lalu `php artisan migrate`. Jangan pernah `migrate:fresh` di database yang berisi data.

## Jebakan

- Total biaya, nota, dan laporan hanya menghitung sparepart `disetujui`. Kode baru yang menjumlah `detailSparepart` wajib memakai scope `disetujui()`.
- `lockForUpdate()` tidak berefek di SQLite; uji kuota bersamaan di MySQL.
