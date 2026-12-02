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
            <header class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-[#1F3864]">Item Dibeli</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <span id="jumlah-item">1 item</span>. Isi sparepart, jumlah, dan harga beli.
                    </p>
                </div>
                <button type="button"
                    class="btn-tambah-item inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-[#E5A919] text-[#1F3864] text-sm font-bold hover:bg-[#c48e0f] transition-colors shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
                    </svg>
                    Tambah Item
                </button>
            </header>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider">
                            <th class="py-3 px-2 w-10 text-center">No</th>
                            <th class="py-3 px-4">Sparepart</th>
                            <th class="py-3 px-4 w-28 text-center">Jumlah</th>
                            <th class="py-3 px-4 w-40 text-right">Harga beli</th>
                            <th class="py-3 px-4 w-36 text-right">Subtotal</th>
                            <th class="py-3 px-4 w-14 text-center">Hapus</th>
                        </tr>
                    </thead>
                    <tbody id="baris-item" class="divide-y divide-slate-100">
                        @foreach ($barisAwal as $index => $item)
                            <tr class="baris-pembelian">
                                <td class="py-2 px-2 text-center text-xs font-bold text-slate-400 nomor-baris">{{ $loop->iteration }}</td>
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
                                <td class="py-2 px-2 text-center">
                                    <button type="button"
                                        class="btn-hapus-item inline-flex items-center justify-center w-8 h-8 rounded-lg text-rose-600 hover:bg-rose-50 transition-colors"
                                        title="Hapus item ini" aria-label="Hapus item ini">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-50/75 font-bold text-slate-800">
                            <td colspan="4" class="py-3 px-4 text-right">Total</td>
                            <td class="py-3 px-4 text-right" id="total-pembelian">Rp 0</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Tombol tambah kedua di bawah tabel: mudah ditemukan setelah mengisi baris terakhir. --}}
            <div class="p-4 border-t border-slate-100">
                <button type="button"
                    class="btn-tambah-item w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl border-2 border-dashed border-[#1F3864]/40 text-[#1F3864] text-sm font-semibold hover:border-[#1F3864] hover:bg-[#1F3864]/5 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
                    </svg>
                    Tambah item lain
                </button>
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
                perbaruiNomor();
            }

            /** Nomor baris, jumlah item, dan status tombol hapus mengikuti isi tabel. */
            function perbaruiNomor() {
                const baris = Array.from(body.querySelectorAll('.baris-pembelian'));
                const hanyaSatu = baris.length === 1;

                baris.forEach((item, urutan) => {
                    item.querySelector('.nomor-baris').textContent = urutan + 1;

                    const hapus = item.querySelector('.btn-hapus-item');
                    hapus.disabled = hanyaSatu;
                    hapus.classList.toggle('opacity-40', hanyaSatu);
                    hapus.classList.toggle('cursor-not-allowed', hanyaSatu);
                    hapus.title = hanyaSatu ? 'Minimal satu item dalam satu nota' : 'Hapus item ini';
                });

                const label = document.getElementById('jumlah-item');
                if (label) label.textContent = `${baris.length} item`;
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

            function tambahBaris() {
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
            }

            body.querySelectorAll('.baris-pembelian').forEach(pasangBaris);
            document.querySelectorAll('.btn-tambah-item').forEach((tombol) => {
                tombol.addEventListener('click', tambahBaris);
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
