<?php

namespace App\Models;

use App\Support\StatusWarna;
use App\Support\WaktuBisnis;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'kode_pesanan',
    'id_pelanggan',
    'id_mobil',
    'plat_nomor',
    'merk',
    'tipe',
    'id_slot',
    'id_pesanan_asal',
    'bukan_garansi',
    'alasan_bukan_garansi',
    'keluhan',
    'status',
    'kanal_pesan',
    'total_biaya',
    'waktu_pesan',
    'alasan_tolak',
    'target_selesai_at',
    'red_threshold_minutes',
    'deadline_version',
    'datang_at',
    'tidak_datang_at',
    'siap_dicek_at',
    'servis_ulang',
    'batas_ambil_at',
    'hari_inap',
    'denda_inap',
    'selesai_dengan_catatan',
    'catatan_selesai',
    'overdue_detected_at',
])]
class Pesanan extends Model
{
    public const STATUS_MENUNGGU = 'menunggu';

    public const STATUS_DITERIMA = 'diterima';

    public const STATUS_DITOLAK = 'ditolak';

    public const STATUS_DIKERJAKAN = 'dikerjakan';

    public const STATUS_SIAP_DICEK = 'siap_dicek';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_DIBATALKAN = 'dibatalkan';

    public const KANAL_MOBILE = 'mobile';

    public const KANAL_WEB = 'web';

    /**
     * Pesanan yang masih berjalan: menahan mobil dan kuota slotnya.
     */
    public const STATUS_AKTIF = [
        self::STATUS_MENUNGGU,
        self::STATUS_DITERIMA,
        self::STATUS_DIKERJAKAN,
        self::STATUS_SIAP_DICEK,
    ];

    /** Status anak garansi yang mengunci pesanan asal; hangus dan dibatalkan tidak. */
    public const STATUS_GARANSI_MENGUNCI = [
        self::STATUS_MENUNGGU,
        self::STATUS_DITERIMA,
        self::STATUS_DIKERJAKAN,
        self::STATUS_SIAP_DICEK,
        self::STATUS_SELESAI,
    ];

    /**
     * Status yang data pesanannya masih boleh diubah admin; setelah dikerjakan identitas dikunci,
     * tetapi rincian layanan/sparepart tetap bisa ditambah lewat STATUS_BOLEH_RINCIAN.
     */
    public const STATUS_BOLEH_DIUBAH = [
        self::STATUS_MENUNGGU,
        self::STATUS_DITERIMA,
    ];

    /**
     * Status yang masih boleh diubah RINCIANNYA (layanan & sparepart), berbeda dari STATUS_BOLEH_DIUBAH;
     * saat dikerjakan sparepart yang terpakai baru dicatat, tetapi status pesanan tidak bisa diganti bebas.
     */
    public const STATUS_BOLEH_RINCIAN = [
        self::STATUS_MENUNGGU,
        self::STATUS_DITERIMA,
        self::STATUS_DIKERJAKAN,
    ];

    protected $table = 'tb_pesanan';

    protected $primaryKey = 'id_pesanan';

    /** Salinan data mobil diisi saat pesanan dibuat atau mobilnya diganti admin. */
    protected static function booted(): void
    {
        static::saving(function (Pesanan $pesanan): void {
            if (! $pesanan->exists || $pesanan->isDirty('id_mobil')) {
                $pesanan->salinKendaraan(Mobil::find($pesanan->id_mobil));
            }
        });
    }

    /** Salin plat, merk, dan tipe dari mobil ke pesanan ini (belum disimpan). */
    public function salinKendaraan(?Mobil $mobil): void
    {
        if ($mobil !== null) {
            $this->forceFill(['plat_nomor' => $mobil->plat_nomor, 'merk' => $mobil->merk, 'tipe' => $mobil->tipe]);
        }
    }

    /**
     * Mobil seperti saat servis: identitas dan tahun dari mobil, plat, merk, dan tipe
     * dari salinan pesanan. Hanya untuk ditampilkan, jangan disimpan.
     */
    public function kendaraan(): ?Mobil
    {
        if ($this->plat_nomor === null) {
            return $this->mobil;
        }

        return (new Mobil)->forceFill([
            'id_mobil' => $this->id_mobil,
            'id_pelanggan' => $this->mobil?->id_pelanggan,
            'tahun' => $this->mobil?->tahun,
            'plat_nomor' => $this->plat_nomor,
            'merk' => $this->merk,
            'tipe' => $this->tipe,
        ]);
    }

    protected function casts(): array
    {
        return [
            'waktu_pesan' => 'datetime',
            'total_biaya' => 'decimal:2',
            'target_selesai_at' => 'datetime',
            'red_threshold_minutes' => 'integer',
            'deadline_version' => 'integer',
            'overdue_detected_at' => 'datetime',
            'datang_at' => 'datetime',
            'tidak_datang_at' => 'datetime',
            'siap_dicek_at' => 'datetime',
            'servis_ulang' => 'integer',
            'batas_ambil_at' => 'datetime',
            'hari_inap' => 'integer',
            'denda_inap' => 'decimal:2',
            'selesai_dengan_catatan' => 'boolean',
            'bukan_garansi' => 'boolean',
        ];
    }

    /**
     * Batasi ke pesanan milik satu pelanggan. Semua endpoint mobile wajib
     * memakai scope ini agar pelanggan tidak pernah melihat data pelanggan lain.
     */
    public function scopeUntukPelanggan(Builder $query, int $idPelanggan): Builder
    {
        return $query->where('id_pelanggan', $idPelanggan);
    }

    public function scopeRiwayat(Builder $query): Builder
    {
        return $query->orderByDesc('waktu_pesan');
    }

    /**
     * Cari pesanan lewat kode pesanan, nama pelanggan, atau plat nomor.
     * Dipakai daftar pesanan admin dan autocomplete pencarian global.
     */
    public function scopeCari(Builder $query, string $kata): Builder
    {
        return $query->where(function (Builder $sub) use ($kata) {
            $sub->where('kode_pesanan', 'like', "%{$kata}%")
                ->orWhereHas('pelanggan', fn (Builder $p) => $p->where('nama', 'like', "%{$kata}%"))
                ->orWhere('plat_nomor', 'like', "%{$kata}%")
                ->orWhereHas('mobil', fn (Builder $m) => $m->where('plat_nomor', 'like', "%{$kata}%"));
        });
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class, 'id_pelanggan', 'id_pelanggan');
    }

    public function pesananAsal(): BelongsTo
    {
        return $this->belongsTo(self::class, 'id_pesanan_asal', 'id_pesanan');
    }

    public function pembayaranLunas(): ?Pembayaran
    {
        $pembayaran = $this->relationLoaded('pembayaran')
            ? $this->pembayaran
            : $this->pembayaran()->first();

        return $pembayaran?->sudahLunas() ? $pembayaran : null;
    }

    /** Garansi dimulai dari pembayaran lunas, bukan dari status selesai. */
    public function garansiSampai(): ?Carbon
    {
        if ($this->status !== self::STATUS_SELESAI || $this->selesai_dengan_catatan) {
            return null;
        }

        $pembayaran = $this->pembayaranLunas();

        if ($pembayaran?->waktu_bayar === null) {
            return null;
        }

        return $pembayaran->waktu_bayar->copy()->addDays((int) config('app.garansi_hari'));
    }

    public function garansiBerlaku(): bool
    {
        $batas = $this->garansiSampai();

        return ! $this->selesai_dengan_catatan && $this->id_pesanan_asal === null
            && $batas !== null && $batas->greaterThanOrEqualTo(now())
            && ! self::where('id_pesanan_asal', $this->id_pesanan)
                ->whereIn('status', self::STATUS_GARANSI_MENGUNCI)
                ->exists();
    }

    public function dapatAjukanGaransi(): bool
    {
        return $this->garansiBerlaku()
            && ! self::where('id_mobil', $this->id_mobil)->whereIn('status', self::STATUS_AKTIF)->exists();
    }

    /** Alasan satu baris garansi tidak bisa diajukan; null bila bisa. Dipakai API dan aplikasi. */
    public function alasanGaransi(): ?string
    {
        if ($this->status !== self::STATUS_SELESAI) {
            return 'Garansi hanya untuk pesanan yang sudah selesai.';
        }

        if ($this->id_pesanan_asal !== null) {
            return 'Pesanan garansi tidak dapat digaransi lagi.';
        }

        if ($this->selesai_dengan_catatan) {
            return 'Pesanan selesai dengan catatan tidak mendapat garansi.';
        }

        $garansi = self::where('id_pesanan_asal', $this->id_pesanan)
            ->whereIn('status', self::STATUS_GARANSI_MENGUNCI)
            ->value('kode_pesanan');

        if ($garansi !== null) {
            return "Garansi untuk pesanan ini sudah diajukan ({$garansi}).";
        }

        $batas = $this->garansiSampai();

        if ($batas === null) {
            return 'Garansi berlaku setelah pesanan lunas.';
        }

        if ($batas->isPast()) {
            return 'Garansi berakhir '.WaktuBisnis::tampil($batas)->locale('id')->translatedFormat('j M Y').'.';
        }

        $aktif = self::where('id_mobil', $this->id_mobil)->whereIn('status', self::STATUS_AKTIF)->value('kode_pesanan');

        return $aktif === null ? null : "Mobil sedang dalam pesanan {$aktif}.";
    }

    public function mobil(): BelongsTo
    {
        return $this->belongsTo(Mobil::class, 'id_mobil', 'id_mobil');
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(SlotJadwal::class, 'id_slot', 'id_slot');
    }

    public function detailLayanan(): HasMany
    {
        return $this->hasMany(DetailLayanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function detailSparepart(): HasMany
    {
        return $this->hasMany(DetailSparepart::class, 'id_pesanan', 'id_pesanan');
    }

    public function tesAkhir(): HasOne
    {
        return $this->hasOne(TesAkhir::class, 'id_pesanan', 'id_pesanan')->latestOfMany('putaran');
    }

    public function tesAkhirSemua(): HasMany
    {
        return $this->hasMany(TesAkhir::class, 'id_pesanan', 'id_pesanan')->orderBy('putaran');
    }

    /** Pelanggan boleh berhenti setelah pernah servis ulang dan mobil siap dicek. */
    public function dapatBerhenti(): bool
    {
        return $this->status === self::STATUS_SIAP_DICEK && $this->servis_ulang >= 1;
    }

    public function labelStatus(): string
    {
        return $this->status === self::STATUS_SELESAI && $this->selesai_dengan_catatan
            ? 'Selesai dengan Catatan'
            : StatusWarna::label($this->status);
    }

    public function labelGaransi(): ?string
    {
        if ($this->bukan_garansi) {
            return 'Bukan garansi: '.$this->alasan_bukan_garansi;
        }

        return $this->pesananAsal ? 'Garansi dari '.$this->pesananAsal->kode_pesanan : null;
    }

    /** Di API disebut "penugasan". Urutan: yang masih bertugas, penanggung jawab dulu, lalu urutan dicatat. */
    public function pengerjaan(): HasMany
    {
        return $this->hasMany(Pengerjaan::class, 'id_pesanan', 'id_pesanan')
            ->orderByRaw('dilepas_at IS NULL DESC')
            ->orderByDesc('peran')
            ->orderBy('id_pengerjaan');
    }

    /** Nama tim mekanik yang masih bertugas, contoh "Andi Wijaya, Budi Santoso"; null bila belum ada. */
    public function namaTimMekanik(): ?string
    {
        $nama = $this->pengerjaan
            ->whereNull('dilepas_at')
            ->map(fn (Pengerjaan $tugas) => $tugas->mekanik?->nama)
            ->filter()
            ->implode(', ');

        return $nama === '' ? null : $nama;
    }

    public function riwayatStatus(): HasMany
    {
        return $this->hasMany(RiwayatStatus::class, 'id_pesanan', 'id_pesanan')
            ->orderBy('waktu');
    }

    public function notifikasi(): HasMany
    {
        return $this->hasMany(Notifikasi::class, 'id_pesanan', 'id_pesanan');
    }

    public function pembayaran(): HasOne
    {
        return $this->hasOne(Pembayaran::class, 'id_pesanan', 'id_pesanan');
    }

    /**
     * Riwayat versi deadline servis (penetapan & reschedule).
     */
    public function jadwalPesanan(): HasMany
    {
        return $this->hasMany(JadwalPesanan::class, 'id_pesanan', 'id_pesanan')
            ->orderBy('versi');
    }

    /**
     * Versi deadline yang sedang berlaku, atau null bila belum ditetapkan.
     */
    public function jadwalAktif(): HasOne
    {
        return $this->hasOne(JadwalPesanan::class, 'id_pesanan', 'id_pesanan')
            ->whereNull('berlaku_sampai_at');
    }

    public function punyaDeadline(): bool
    {
        return $this->target_selesai_at !== null;
    }

    /**
     * Total `estimasi_menit` seluruh layanan; hanya saran awal form deadline,
     * tidak pernah disimpan otomatis tanpa koreksi admin.
     */
    public function totalEstimasiMenit(): int
    {
        $detail = $this->relationLoaded('detailLayanan')
            ? $this->detailLayanan
            : $this->detailLayanan()->with('layanan')->get();

        return (int) $detail->sum(fn ($d) => (int) ($d->layanan?->estimasi_menit ?? 0));
    }

    /**
     * Kategori layanan yang butuh keahlian khusus, untuk tanda "Cocok" di modal terima;
     * perawatan rutin dilewati karena bisa dikerjakan siapa saja.
     *
     * @return array<int, string>
     */
    public function kategoriKeahlian(): array
    {
        $detail = $this->relationLoaded('detailLayanan')
            ? $this->detailLayanan
            : $this->detailLayanan()->with('layanan')->get();

        return $detail
            ->map(fn ($d) => mb_strtolower(trim((string) $d->layanan?->kategori)))
            ->filter(fn (string $kategori): bool => $kategori !== '' && $kategori !== 'perawatan rutin')
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Waktu mekanik benar-benar mulai bekerja dari penugasan pertama; berbeda dari
     * `waktu_pesan` dan awal slot, dipakai menentukan state countdown `pending` vs aktif.
     */
    public function waktuMulaiAktual(): ?Carbon
    {
        $pengerjaan = $this->relationLoaded('pengerjaan')
            ? $this->pengerjaan
            : $this->pengerjaan()->get();

        return $pengerjaan
            ->pluck('waktu_mulai')
            ->filter()
            ->sort()
            ->first();
    }

    /** Pesanan yang sudah final tidak menerima perubahan deadline. */
    public function statusTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_SELESAI,
            self::STATUS_DITOLAK,
            self::STATUS_DIBATALKAN,
        ], true);
    }

    /**
     * Jendela slot sudah berakhir menurut waktu bisnis (WIB); pesanan walk-in tanpa slot
     * tidak pernah dianggap lewat.
     */
    public function slotSudahBerakhir(): bool
    {
        $slot = $this->slot;

        if ($slot === null) {
            return false;
        }

        return WaktuBisnis::gabung($slot->tanggal, $slot->jam_selesai)
            ->lessThanOrEqualTo(WaktuBisnis::sekarang());
    }

    /**
     * Bengkel sudah tutup di hari slot (config app.jam_tutup, WIB). Pesanan yang belum
     * datang baru hangus di sini, supaya pelanggan yang telat masih bisa dilayani walk-in.
     */
    public function bengkelSudahTutupHariSlot(): bool
    {
        $slot = $this->slot;

        if ($slot === null) {
            return false;
        }

        return WaktuBisnis::gabung($slot->tanggal, config('app.jam_tutup'))
            ->lessThanOrEqualTo(WaktuBisnis::sekarang());
    }

    /** Jam mobil dijadwalkan datang (mulai slot, waktu bisnis); null bila tanpa slot. */
    public function waktuMulaiSlot(): ?Carbon
    {
        $slot = $this->slot;

        return $slot === null ? null : WaktuBisnis::gabung($slot->tanggal, $slot->jam_mulai);
    }

    /** Batas pelanggan dianggap terlambat: jam mulai slot + toleransi; null bila tanpa slot. */
    public function batasTerlambat(): ?Carbon
    {
        return $this->waktuMulaiSlot()?->addMinutes((int) config('app.toleransi_telat_menit'));
    }

    /**
     * Pesanan diterima yang boleh ditandai "Tidak Datang": tanpa slot kapan saja,
     * dengan slot setelah toleransi keterlambatan habis.
     */
    public function bolehTandaiKedatangan(): bool
    {
        if ($this->status !== self::STATUS_DITERIMA || $this->datang_at !== null) {
            return false;
        }

        $batas = $this->batasTerlambat();

        return $batas === null || $batas->lessThanOrEqualTo(WaktuBisnis::sekarang());
    }

    /** Pesanan diterima yang mobilnya belum dicatat datang: estimasi dan pengerjaan belum boleh. */
    public function menungguKedatangan(): bool
    {
        return $this->status === self::STATUS_DITERIMA && $this->datang_at === null;
    }

    public function dapatDiubah(): bool
    {
        return in_array($this->status, self::STATUS_BOLEH_DIUBAH, true);
    }

    /**
     * Hanya pesanan buatan admin yang belum diproses; pesanan mobile ditolak lewat
     * alur tolak agar tidak hilang diam-diam dari aplikasi pelanggan.
     */
    public function dapatDihapus(): bool
    {
        return $this->status === self::STATUS_MENUNGGU && $this->kanal_pesan === self::KANAL_WEB;
    }

    /** Pelanggan boleh membatalkan kapan saja sebelum mobil datang, seperti dealer resmi. */
    public function dapatDibatalkan(): bool
    {
        return in_array($this->status, [self::STATUS_MENUNGGU, self::STATUS_DITERIMA], true) && $this->datang_at === null;
    }

    /**
     * Jumlah pesanan per status untuk sidebar dan tab daftar, status kosong bernilai 0.
     *
     * @return array<string, int>
     */
    public static function jumlahPerStatus(): array
    {
        $hitungan = self::selectRaw('status, count(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $lengkap = [];
        foreach ([
            self::STATUS_MENUNGGU,
            self::STATUS_DITERIMA,
            self::STATUS_DIKERJAKAN,
            self::STATUS_SIAP_DICEK,
            self::STATUS_SELESAI,
            self::STATUS_DITOLAK,
            self::STATUS_DIBATALKAN,
        ] as $status) {
            $lengkap[$status] = (int) ($hitungan[$status] ?? 0);
        }

        return $lengkap;
    }
}
