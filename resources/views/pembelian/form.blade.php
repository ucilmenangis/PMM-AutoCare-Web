@php
    $itemLama = old('items', []);
    $barisAwal = count($itemLama) > 0 ? $itemLama : [['id_sparepart' => '', 'jumlah' => 1, 'harga_beli' => '']];
    $hariIni = \App\Support\WaktuBisnis::tanggalHariIni();
@endphp

<x-layout-admin title="Catat Pembelian | PMM AutoCare"
    description="Form pembelian sparepart ke pemasok"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80">
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Catat Pembelian</h1>
        <p class="text-slate-500 text-sm mt-1">Stok bertambah setelah nota disimpan.</p>
    </header>

    @if ($errors->any())
        <ul class="text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3 space-y-1">
            @foreach ($errors->all() as $pesan)
                <li>{{ $pesan }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('admin.pembelian.store') }}" class="space-y-4">
        @csrf

        <section class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
                Pemasok
                <select name="id_pemasok" required
                    class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
                    <option value="">Pilih pemasok</option>
                    @foreach ($daftarPemasok as $pemasok)
                        <option value="{{ $pemasok->id_pemasok }}" @selected((int) old('id_pemasok') === $pemasok->id_pemasok)>
                            {{ $pemasok->nama }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
                Tanggal
                <input type="date" name="tanggal" required max="{{ $hariIni }}"
                    value="{{ old('tanggal', $hariIni) }}"
                    class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
            </label>

            <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
                Status bayar
                <select name="status_bayar" id="status-bayar" required
                    class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
                    <option value="tunai" @selected(old('status_bayar', 'tunai') === 'tunai')>Tunai</option>
                    <option value="utang" @selected(old('status_bayar') === 'utang')>Utang</option>
                </select>
            </label>

            <label id="kotak-jatuh-tempo" class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider">
                Jatuh tempo
                <input type="date" name="jatuh_tempo" value="{{ old('jatuh_tempo') }}"
                    class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
            </label>

            <label class="flex flex-col gap-1 text-xs font-bold text-slate-600 uppercase tracking-wider sm:col-span-2 lg:col-span-4">
                Catatan
                <input type="text" name="catatan" maxlength="255" value="{{ old('catatan') }}"
                    placeholder="Opsional, misalnya nomor nota dari pemasok"
                    class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800">
            </label>
        </section>

        <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
            <header class="p-5 border-b border-slate-100 flex items-center justify-between gap-3">
                <h2 class="text-lg font-bold text-[#1F3864]">Item Dibeli</h2>
                <button type="button" id="btn-tambah-item"
                    class="px-3 py-1.5 rounded-lg border border-[#1F3864] text-[#1F3864] text-xs font-semibold hover:bg-[#1F3864] hover:text-white transition-colors">
                    Tambah item
                </button>
            </header>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider">
                            <th class="py-3 px-4">Sparepart</th>
                            <th class="py-3 px-4 w-28 text-center">Jumlah</th>
                            <th class="py-3 px-4 w-40 text-right">Harga beli</th>
                            <th class="py-3 px-4 w-36 text-right">Subtotal</th>
                            <th class="py-3 px-4 w-16"></th>
                        </tr>
                    </thead>
                    <tbody id="baris-item" class="divide-y divide-slate-100">
                        @foreach ($barisAwal as $index => $item)
                            <tr class="baris-pembelian">
                                <td class="py-2 px-4">
                                    <input type="search" class="filter-sparepart mb-1 w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-2 py-1"
                                        placeholder="Cari sparepart...">
                                    <select name="items[{{ $index }}][id_sparepart]" required
                                        class="pilih-sparepart w-full text-sm bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5">
                                        <option value="">Pilih sparepart</option>
                                        @foreach ($daftarSparepart as $sparepart)
                                            <option value="{{ $sparepart->id_sparepart }}"
                                                data-harga="{{ (float) $sparepart->harga_beli }}"
                                                @selected((int) ($item['id_sparepart'] ?? 0) === $sparepart->id_sparepart)>
                                                {{ $sparepart->nama }} ({{ $sparepart->satuan }}) — stok {{ $sparepart->stok }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="py-2 px-4 text-center">
                                    <input type="number" name="items[{{ $index }}][jumlah]" min="1" max="10000" required
                                        value="{{ $item['jumlah'] ?? 1 }}"
                                        class="input-jumlah w-24 text-sm text-center bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5">
                                </td>
                                <td class="py-2 px-4 text-right">
                                    <input type="number" name="items[{{ $index }}][harga_beli]" min="1" max="100000000" required
                                        value="{{ $item['harga_beli'] ?? '' }}"
                                        class="input-harga w-36 text-sm text-right bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5">
                                </td>
                                <td class="py-2 px-4 text-right subtotal-baris font-semibold text-slate-700">Rp 0</td>
                                <td class="py-2 px-4 text-center">
                                    <button type="button"
                                        class="btn-hapus-item text-xs font-semibold text-rose-600 hover:underline">Hapus</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-50/75 font-bold text-slate-800">
                            <td colspan="3" class="py-3 px-4 text-right">Total</td>
                            <td class="py-3 px-4 text-right" id="total-pembelian">Rp 0</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <div class="flex justify-end gap-2">
            <a href="{{ route('admin.pembelian.index') }}"
                class="px-4 py-2.5 rounded-xl border border-slate-200 text-sm font-semibold text-slate-600 hover:bg-slate-100">
                Batal
            </a>
            <button type="submit"
                class="px-4 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white text-sm font-semibold">
                Simpan pembelian
            </button>
        </div>
    </form>

    <script>
        (function () {
            const body = document.getElementById('baris-item');
            const status = document.getElementById('status-bayar');
            const kotakJatuhTempo = document.getElementById('kotak-jatuh-tempo');
            let nomor = {{ count($barisAwal) }};

            const rupiah = (nilai) => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(nilai));

            function hitung() {
                let total = 0;
                body.querySelectorAll('.baris-pembelian').forEach((baris) => {
                    const jumlah = Number(baris.querySelector('.input-jumlah').value) || 0;
                    const harga = Number(baris.querySelector('.input-harga').value) || 0;
                    const subtotal = jumlah * harga;
                    baris.querySelector('.subtotal-baris').textContent = rupiah(subtotal);
                    total += subtotal;
                });
                document.getElementById('total-pembelian').textContent = rupiah(total);
            }

            function pasangBaris(baris) {
                baris.querySelector('.filter-sparepart').addEventListener('input', (e) => {
                    const kata = e.target.value.toLowerCase();
                    baris.querySelectorAll('.pilih-sparepart option').forEach((opsi) => {
                        if (!opsi.value) return;
                        opsi.hidden = kata !== '' && !opsi.textContent.toLowerCase().includes(kata);
                    });
                });
                baris.querySelector('.btn-hapus-item').addEventListener('click', () => {
                    if (body.querySelectorAll('.baris-pembelian').length > 1) {
                        baris.remove();
                        hitung();
                    }
                });
                baris.querySelectorAll('input, select').forEach((input) => input.addEventListener('input', hitung));
                baris.querySelector('.pilih-sparepart').addEventListener('change', (e) => {
                    const harga = e.target.selectedOptions[0]?.dataset.harga;
                    const inputHarga = baris.querySelector('.input-harga');
                    if (harga && inputHarga.value === '') inputHarga.value = harga;
                    hitung();
                });
            }

            body.querySelectorAll('.baris-pembelian').forEach(pasangBaris);

            document.getElementById('btn-tambah-item').addEventListener('click', () => {
                const contoh = body.querySelector('.baris-pembelian');
                const baru = contoh.cloneNode(true);
                baru.querySelectorAll('input, select').forEach((input) => {
                    input.name = input.name.replace(/items\[\d+]/, 'items[' + nomor + ']');
                    if (input.classList.contains('filter-sparepart')) input.value = '';
                    if (input.classList.contains('input-jumlah')) input.value = 1;
                    if (input.classList.contains('input-harga')) input.value = '';
                    if (input.classList.contains('pilih-sparepart')) input.value = '';
                });
                baru.querySelector('.subtotal-baris').textContent = 'Rp 0';
                body.appendChild(baru);
                pasangBaris(baru);
                nomor++;
                hitung();
            });

            function aturJatuhTempo() {
                kotakJatuhTempo.classList.toggle('hidden', status.value !== 'utang');
            }
            status.addEventListener('change', aturJatuhTempo);
            aturJatuhTempo();
            hitung();
        })();
    </script>
</x-layout-admin>
