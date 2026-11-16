@php
    $modeUbah = isset($pesanan);
    $mobilTerpilih = $pesanan->id_mobil ?? ($asalGaransi ?? null)?->id_mobil ?? '';
    $slotTerpilih = $pesanan->id_slot ?? '';
    $layananTerpilih = $modeUbah
        ? $pesanan->detailLayanan->pluck('jumlah', 'id_layanan')->all()
        : [];
    $kelasInput = 'w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white font-semibold shadow-sm';
    $kelasLabel = 'block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5';
@endphp

{{-- Data pelanggan + mobilnya untuk pilihan mobil bertingkat di app.js --}}
<script type="application/json" id="data-pelanggan-pesanan">@json($daftarPelanggan)</script>

<form id="form-pesanan" action="{{ $aksiUrl }}" data-method="{{ $modeUbah ? 'put' : 'post' }}" method="post"
    class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80 space-y-6">
    @csrf
    @if ($asalGaransi ?? null)
        <input type="hidden" name="id_pesanan_asal" value="{{ $asalGaransi->id_pesanan }}">
        <p class="font-semibold">Garansi dari {{ $asalGaransi->kode_pesanan }}</p>
    @endif

    <section class="space-y-4">
        <h2 class="text-sm font-extrabold text-[#1F3864] uppercase tracking-wider">Pelanggan &amp; Kendaraan</h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="pesanan-pelanggan" class="{{ $kelasLabel }}">
                    Pelanggan <span class="text-rose-500">*</span>
                </label>
                @if ($modeUbah || ($asalGaransi ?? null))
                    <input type="hidden" id="pesanan-pelanggan" name="id_pelanggan" value="{{ ($pesanan ?? $asalGaransi)->id_pelanggan }}">
                    <p class="{{ $kelasInput }} bg-slate-100">
                        {{ ($pesanan ?? $asalGaransi)->pelanggan?->nama }}
                    </p>
                @else
                    {{-- Dropdown dengan pencarian; nilai terpilih disimpan di input tersembunyi --}}
                    <input type="hidden" id="pesanan-pelanggan" name="id_pelanggan" value="">
                    <div id="pilih-pelanggan" class="relative">
                        <button type="button" id="pilih-pelanggan-tombol" aria-haspopup="listbox" aria-expanded="false"
                            aria-controls="pilih-pelanggan-panel"
                            class="{{ $kelasInput }} flex items-center justify-between gap-2 text-left cursor-pointer">
                            <span id="pilih-pelanggan-label" class="truncate text-slate-400">Pilih pelanggan terdaftar</span>
                            <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>
                        <div id="pilih-pelanggan-panel"
                            class="hidden absolute z-30 mt-1 w-full bg-white border border-slate-200 rounded-xl shadow-lg overflow-hidden">
                            <div class="p-2 border-b border-slate-100">
                                <label for="pilih-pelanggan-cari" class="sr-only">Cari pelanggan</label>
                                <input type="search" id="pilih-pelanggan-cari" autocomplete="off"
                                    role="combobox" aria-controls="pilih-pelanggan-daftar" aria-expanded="true"
                                    placeholder="Cari nama, no HP, atau plat nomor"
                                    class="w-full text-sm bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white">
                            </div>
                            <ul id="pilih-pelanggan-daftar" role="listbox" aria-label="Daftar pelanggan"
                                class="max-h-64 overflow-y-auto py-1"></ul>
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-400 mt-1">Pelanggan baru mendaftar sendiri lewat aplikasi mobile.</p>
                @endif
            </div>

            <div>
                <label for="pesanan-mobil" class="{{ $kelasLabel }}">
                    Mobil <span class="text-rose-500">*</span>
                </label>
                <select id="pesanan-mobil" name="id_mobil" required data-terpilih="{{ $mobilTerpilih }}"
                    class="{{ $kelasInput }}">
                    <option value="">Pilih pelanggan terlebih dahulu</option>
                </select>
            </div>
        </div>
    </section>

    <section class="space-y-4 border-t border-slate-100 pt-5">
        <h2 class="text-sm font-extrabold text-[#1F3864] uppercase tracking-wider">Jadwal Servis</h2>

        <div>
            <label for="pesanan-slot" class="{{ $kelasLabel }}">Slot Jadwal</label>
            <select id="pesanan-slot" name="id_slot" class="{{ $kelasInput }}">
                <option value="">Tanpa slot (walk-in, datang langsung)</option>
                {{-- Slot hanya dibuka untuk hari berjalan (sekitar 5 per hari), jadi select biasa cukup; dikelompokkan per tanggal. --}}
                @foreach ($daftarSlot->groupBy(fn ($slot) => $slot->tanggal->toDateString()) as $slotHari)
                    <optgroup label="{{ $slotHari->first()->tanggal->translatedFormat('l, d F Y') }}">
                        @foreach ($slotHari as $slot)
                            <option value="{{ $slot->id_slot }}" @selected((string) $slotTerpilih === (string) $slot->id_slot)>
                                {{ substr($slot->jam_mulai, 0, 5) }} s.d. {{ substr($slot->jam_selesai, 0, 5) }}
                                (sisa {{ $slot->sisa_kuota }} dari {{ $slot->kapasitas }})
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <p class="text-[11px] text-slate-400 mt-1">
                Hanya slot yang dibuka dan belum penuh. Walk-in tidak memakai kuota.
            </p>
        </div>
    </section>

    <section class="space-y-4 border-t border-slate-100 pt-5">
        <h2 class="text-sm font-extrabold text-[#1F3864] uppercase tracking-wider">
            Layanan Servis <span class="text-slate-400 normal-case font-semibold tracking-normal">(opsional)</span>
        </h2>
        <p class="text-[11px] text-slate-400 -mt-2">
            Kosongkan bila layanan belum ditentukan; layanan dan sparepart ditetapkan setelah pemeriksaan mekanik.
        </p>

        @if ($daftarLayanan->isEmpty())
            <p class="text-sm text-slate-500">Belum ada layanan aktif.</p>
        @else
            <ul class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden">
                @foreach ($daftarLayanan as $i => $layanan)
                    @php $jumlahLama = $layananTerpilih[$layanan->id_layanan] ?? null; @endphp
                    <li class="baris-layanan flex items-center gap-3 px-4 py-3 bg-white">
                        <input type="checkbox" id="layanan-{{ $layanan->id_layanan }}"
                            name="detail_layanan[{{ $i }}][id_layanan]" value="{{ $layanan->id_layanan }}"
                            @checked($jumlahLama !== null)
                            class="cek-layanan w-4 h-4 accent-[#1F3864] cursor-pointer">
                        <label for="layanan-{{ $layanan->id_layanan }}" class="flex-1 min-w-0 cursor-pointer">
                            <span class="block text-sm font-semibold text-slate-800">{{ $layanan->nama_layanan }}</span>
                            <span class="block text-xs text-slate-500">
                                Rp {{ number_format((float) (($asalGaransi ?? null) || ($pesanan ?? null)?->id_pesanan_asal ? 0 : $layanan->harga_jasa), 0, ',', '.') }}
                                @if ($layanan->estimasi_menit)
                                    · ± {{ $layanan->estimasi_menit }} menit
                                @endif
                            </span>
                        </label>
                        {{-- Jasa dikerjakan satu kali per mobil; ikut terkirim hanya saat dicentang. --}}
                        <input type="hidden" name="detail_layanan[{{ $i }}][jumlah]" value="1"
                            @disabled($jumlahLama === null) class="jumlah-layanan">
                    </li>
                @endforeach
            </ul>
            <p class="text-[11px] text-slate-400">
                Setiap layanan dikerjakan satu kali per mobil.
            </p>
            @if ($modeUbah)
                <p class="text-[11px] text-slate-400">Layanan yang sudah ada tetap memakai tarif saat dipesan.</p>
            @endif
        @endif
    </section>

    <section class="space-y-4 border-t border-slate-100 pt-5">
        <div>
            <label for="pesanan-keluhan" class="{{ $kelasLabel }}">
                Keluhan Kendaraan <span class="text-rose-500">*</span>
            </label>
            <textarea id="pesanan-keluhan" name="keluhan" rows="4" required maxlength="2000"
                placeholder="Contoh: mesin bergetar saat idle, AC kurang dingin"
                class="{{ $kelasInput }} font-medium">{{ $pesanan->keluhan ?? '' }}</textarea>
        </div>
    </section>

    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
        <a href="{{ $modeUbah ? route('admin.pesanan.show', $pesanan) : route('admin.pesanan.index') }}"
            class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
            Batal
        </a>
        <button type="submit"
            class="px-5 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg inline-flex items-center gap-2 cursor-pointer disabled:opacity-60">
            <svg class="w-4 h-4 text-[#E5A919]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
            </svg>
            {{ $modeUbah ? 'Simpan Perubahan' : 'Buat Pesanan' }}
        </button>
    </div>
</form>
