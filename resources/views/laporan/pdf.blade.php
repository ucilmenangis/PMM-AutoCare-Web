@php
    $labelStatus = [
        'menunggu' => 'Menunggu',
        'diterima' => 'Diterima',
        'ditolak' => 'Ditolak',
        'dikerjakan' => 'Dikerjakan',
        'siap_dicek' => 'Siap dicek',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
    ];
    $bayar = $rasioNonTunai['ringkasan'];
    $bayarTotal = $bayar['total_transaksi'];
    $bayarNominal = array_sum($bayar['nominal_per_jenis']);
    $stok = $stok ?? [];
    $kinerja = $kinerja ?? [];
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Laporan Bengkel {{ $rentang['label'] }}</title>
    <style>
        @page {
            margin: 22mm 14mm 16mm 14mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8pt;
            line-height: 1.35;
            color: #1F2937;
            margin: 0;
        }

        /* Kop dan kaki menempel di area margin, tidak memakan tinggi isi. */
        .kop {
            position: fixed;
            top: -16mm;
            left: 0;
            right: 0;
            height: 15mm;
            border-bottom: 1pt solid #1F3864;
            padding-bottom: 2mm;
        }

        .kop-tabel {
            width: 100%;
            border-collapse: collapse;
        }

        .kop-tabel td {
            padding: 0;
            border: 0;
            vertical-align: bottom;
        }

        .merek {
            font-size: 13pt;
            font-weight: bold;
            color: #1F3864;
            letter-spacing: 0.5pt;
        }

        .kop-judul {
            text-align: right;
            font-size: 11pt;
            font-weight: bold;
            color: #1F3864;
        }

        .kop-meta {
            font-size: 7pt;
            color: #64748B;
            margin-top: 1.5mm;
        }

        .kaki {
            position: fixed;
            bottom: -11mm;
            left: 0;
            right: 0;
            height: 8mm;
            border-top: 0.4pt solid #CBD5E1;
            padding-top: 1.5mm;
            font-size: 7pt;
            color: #64748B;
        }

        h2 {
            font-size: 10pt;
            font-weight: bold;
            color: #1F3864;
            text-transform: uppercase;
            letter-spacing: 0.4pt;
            border-bottom: 0.5pt solid #CBD5E1;
            padding-bottom: 1.5mm;
            margin: 6mm 0 2mm;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background-color: #EFF3F9;
            color: #1F3864;
            font-size: 8pt;
            font-weight: bold;
            text-align: left;
            padding: 2.5pt 4pt;
            border: 0.4pt solid #CBD5E1;
            border-bottom: 1pt solid #1F3864;
        }

        td {
            padding: 2.5pt 4pt;
            border: 0.4pt solid #CBD5E1;
            vertical-align: top;
        }

        .genap td {
            background-color: #FAFBFD;
        }

        thead {
            display: table-header-group;
        }

        tr {
            page-break-inside: avoid;
        }

        .blok {
            page-break-inside: avoid;
        }

        .kanan {
            text-align: right;
        }

        .tengah {
            text-align: center;
        }

        .tebal {
            font-weight: bold;
        }

        .total td {
            font-weight: bold;
            background-color: #F1F5F9;
        }

        .kosong {
            color: #64748B;
            font-style: italic;
            text-align: center;
        }

        .sel {
            width: 50%;
            padding: 4mm;
        }

        .label {
            font-size: 7pt;
            color: #64748B;
            text-transform: uppercase;
            letter-spacing: 0.3pt;
        }

        .angka {
            font-size: 12pt;
            font-weight: bold;
            color: #1F3864;
            margin-top: 1mm;
        }

        .keterangan {
            font-size: 7pt;
            color: #64748B;
        }

        .catatan {
            margin-top: 6mm;
            padding-top: 2mm;
            border-top: 0.4pt solid #CBD5E1;
            font-size: 7pt;
            color: #64748B;
        }
    </style>
</head>

<body>
    <div class="kop">
        <table class="kop-tabel">
            <tr>
                <td><span class="merek">PMM AUTOCARE</span></td>
                <td class="kop-judul">Laporan Bengkel</td>
            </tr>
        </table>
        <div class="kop-meta">
            Periode {{ $rentang['label'] }} &middot; Dibuat {{ $dibuat_pada }} &middot; oleh {{ $dibuat_oleh }}
        </div>
    </div>

    <div class="kaki">Pendapatan dihitung dari pembayaran lunas menurut tanggal bayar.</div>

    <h2>Ringkasan</h2>
    <table>
        <tr>
            <td class="sel">
                <div class="label">Pesanan Masuk</div>
                <div class="angka">{{ $transaksi['ringkasan']['total_pesanan'] }}</div>
                <div class="keterangan">{{ $transaksi['ringkasan']['pesanan_selesai'] }} selesai,
                    {{ $transaksi['ringkasan']['pesanan_batal'] }} ditolak/dibatalkan</div>
            </td>
            <td class="sel">
                <div class="label">Pendapatan Servis</div>
                <div class="angka">Rp {{ number_format($transaksi['ringkasan']['total_pendapatan'], 0, ',', '.') }}</div>
                <div class="keterangan">dari {{ $bayar['total_transaksi'] }} pembayaran lunas</div>
            </td>
        </tr>
        <tr>
            <td class="sel">
                <div class="label">Mulai Dikerjakan</div>
                <div class="angka">{{ $produktivitas['ringkasan']['total_pengerjaan'] }}</div>
                <div class="keterangan">{{ $produktivitas['ringkasan']['pengerjaan_selesai'] }} sudah selesai</div>
            </td>
            <td class="sel">
                <div class="label">Rasio Non-Tunai</div>
                <div class="angka">{{ $bayar['rasio_non_tunai'] }}%</div>
                <div class="keterangan">dari transaksi tunai dan transfer</div>
            </td>
        </tr>
    </table>

    <div class="blok">
        <h2>Pesanan per Status</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:70%">Status</th>
                    <th style="width:30%" class="tengah">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($transaksi['ringkasan']['pesanan_per_status'] as $status => $jumlah)
                    <tr class="{{ $loop->even ? 'genap' : '' }}">
                        <td>{{ $labelStatus[$status] ?? $status }}</td>
                        <td class="tengah">{{ $jumlah }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td>Total pesanan</td>
                    <td class="tengah">{{ $transaksi['ringkasan']['total_pesanan'] }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="blok">
        <h2>Pembayaran per Jenis</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:40%">Jenis</th>
                    <th style="width:25%" class="tengah">Transaksi</th>
                    <th style="width:35%" class="kanan">Nominal</th>
                </tr>
            </thead>
            <tbody>
                @foreach (['tunai' => 'Tunai', 'transfer' => 'Transfer', 'garansi' => 'Garansi'] as $kunci => $label)
                    @php
                        $jumlahJenis = [
                            'tunai' => $bayar['transaksi_tunai'],
                            'transfer' => $bayar['transaksi_non_tunai'],
                            'garansi' => $bayar['transaksi_garansi'],
                        ][$kunci];
                    @endphp
                    <tr class="{{ $loop->even ? 'genap' : '' }}">
                        <td>{{ $label }}</td>
                        <td class="tengah">{{ $jumlahJenis }}</td>
                        <td class="kanan">Rp {{ number_format($bayar['nominal_per_jenis'][$kunci] ?? 0, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td>Total</td>
                    <td class="tengah">{{ $bayarTotal }}</td>
                    <td class="kanan">Rp {{ number_format($bayarNominal, 0, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <h2>Rincian Harian</h2>
    <table>
        <thead>
            <tr>
                <th style="width:18%">Tanggal</th>
                <th style="width:13%" class="tengah">Masuk</th>
                <th style="width:15%" class="tengah">Dikerjakan</th>
                <th style="width:13%" class="tengah">Lunas</th>
                <th style="width:41%" class="kanan">Pendapatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($harian as $baris)
                <tr class="{{ $loop->even ? 'genap' : '' }}">
                    <td>{{ \Carbon\Carbon::parse($baris['tanggal'])->translatedFormat('d M Y') }}</td>
                    <td class="tengah">{{ $baris['pesanan'] }}</td>
                    <td class="tengah">{{ $baris['pengerjaan'] }}</td>
                    <td class="tengah">{{ $baris['transaksi'] }}</td>
                    <td class="kanan">
                        Rp {{ number_format((float) $baris['pendapatan'], 0, ',', '.') }}
                        @if ($baris['transaksi'] > 0)
                            <div class="keterangan">non-tunai {{ $baris['rasio_non_tunai'] }}%</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="kosong">Belum ada data pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <h2>Stok dan Pemakaian Sparepart</h2>
    <p class="keterangan">
        Total {{ $stok['ringkasan']['total_item'] ?? 0 }} item &middot;
        {{ $stok['ringkasan']['stok_habis'] ?? 0 }} habis &middot;
        {{ $stok['ringkasan']['stok_menipis'] ?? 0 }} menipis &middot;
        {{ $stok['ringkasan']['unit_terpakai'] ?? 0 }} unit terpakai &middot;
        nilai Rp {{ number_format($stok['ringkasan']['nilai_pemakaian'] ?? 0, 0, ',', '.') }} &middot;
        modal persediaan Rp {{ number_format($stok['ringkasan']['nilai_modal'] ?? 0, 0, ',', '.') }} &middot;
        nilai jual Rp {{ number_format($stok['ringkasan']['nilai_jual'] ?? 0, 0, ',', '.') }}
    </p>

    <table>
        <thead>
            <tr>
                <th style="width:40%">Sparepart</th>
                <th style="width:15%" class="tengah">Terpakai</th>
                <th style="width:25%" class="kanan">Nilai</th>
                <th style="width:20%" class="tengah">Stok Sekarang</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($stok['pemakaian'] ?? [] as $item)
                <tr class="{{ $loop->even ? 'genap' : '' }}">
                    <td>{{ $item['nama'] }}</td>
                    <td class="tengah">{{ $item['jumlah_terpakai'] }} {{ $item['satuan'] }}</td>
                    <td class="kanan">Rp {{ number_format($item['nilai_terpakai'], 0, ',', '.') }}</td>
                    <td class="tengah">{{ $item['stok'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="kosong">Belum ada pemakaian pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="blok">
        <h2>Stok Kritis</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:50%">Sparepart</th>
                    <th style="width:25%" class="tengah">Stok / Minimal</th>
                    <th style="width:25%" class="tengah">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($stok['stok_kritis'] ?? [] as $item)
                    <tr class="{{ $loop->even ? 'genap' : '' }}">
                        <td>{{ $item['nama'] }}</td>
                        <td class="tengah">{{ $item['stok'] }} / {{ $item['stok_minimal'] }} {{ $item['satuan'] }}</td>
                        <td class="tengah">{{ ucfirst($item['status']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="kosong">Semua stok di atas batas minimal.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="blok">
        <h2>Pembelian Sparepart</h2>
        <p class="keterangan">
            {{ $pembelian['ringkasan']['jumlah_nota'] ?? 0 }} nota &middot;
            tunai Rp {{ number_format($pembelian['ringkasan']['tunai'] ?? 0, 0, ',', '.') }} &middot;
            utang Rp {{ number_format($pembelian['ringkasan']['utang'] ?? 0, 0, ',', '.') }}
            @if (($pembelian['ringkasan']['utang_belum_lunas'] ?? 0) > 0)
                (Rp {{ number_format($pembelian['ringkasan']['utang_belum_lunas'], 0, ',', '.') }} belum lunas)
            @endif
        </p>
        <table>
            <thead>
                <tr>
                    <th style="width:50%">Pemasok</th>
                    <th style="width:20%" class="tengah">Nota</th>
                    <th style="width:30%" class="kanan">Total Beli</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pembelian['per_pemasok'] ?? [] as $baris)
                    <tr class="{{ $loop->even ? 'genap' : '' }}">
                        <td>{{ $baris['nama'] }}</td>
                        <td class="tengah">{{ $baris['jumlah_nota'] }}</td>
                        <td class="kanan">Rp {{ number_format($baris['total'], 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="kosong">Belum ada pembelian pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2>Kinerja Mekanik</h2>
    <table>
        <thead>
            <tr>
                <th style="width:30%">Mekanik</th>
                <th style="width:12%" class="tengah">Pesanan</th>
                <th style="width:12%" class="tengah">Selesai</th>
                <th style="width:18%" class="kanan">Total Jam</th>
                <th style="width:14%" class="kanan">Rata-rata</th>
                <th style="width:14%" class="tengah">Berjalan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($kinerja['daftar'] ?? [] as $mekanik)
                <tr class="{{ $loop->even ? 'genap' : '' }}">
                    <td>
                        {{ $mekanik['nama'] }}
                        <div class="keterangan">
                            PJ {{ $mekanik['sebagai_penanggung_jawab'] }}
                            @if ($mekanik['dihapus'])
                                &middot; dihapus
                            @elseif (! $mekanik['aktif'])
                                &middot; nonaktif
                            @endif
                        </div>
                    </td>
                    <td class="tengah">{{ $mekanik['jumlah_pesanan'] }}</td>
                    <td class="tengah">{{ $mekanik['pesanan_selesai'] }}</td>
                    <td class="kanan">{{ intdiv($mekanik['total_menit'], 60) }} jam
                        {{ $mekanik['total_menit'] % 60 }} mnt</td>
                    <td class="kanan">{{ $mekanik['rata_rata_menit'] }} mnt</td>
                    <td class="tengah">{{ $mekanik['sedang_berjalan'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="kosong">Belum ada pengerjaan pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="catatan">
        Pendapatan dihitung dari pembayaran berstatus lunas menurut tanggal bayar, bukan tanggal
        pesan. Satu mobil yang dikerjakan beberapa mekanik dihitung satu pesanan untuk setiap
        mekanik, sehingga jumlah per mekanik bisa melebihi total pesanan unik
        ({{ $kinerja['ringkasan']['total_pesanan_unik'] ?? 0 }} pesanan).
    </div>
</body>

</html>
