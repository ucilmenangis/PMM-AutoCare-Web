<x-layout-admin title="Pelanggan & Kendaraan | PMM AutoCare"
    description="Pelanggan dan kendaraan PMM AutoCare: pindah pemilik mobil bekas dan reset password"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        <x-sidebar-info judul="Akun Dibuat dari Aplikasi">
            Pelanggan mendaftar sendiri lewat aplikasi. Di sini admin hanya memindahkan mobil bekas ke
            pemilik baru dan memberi password sementara untuk pelanggan yang lupa.
        </x-sidebar-info>
    </x-slot:info>

    <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80">
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Pelanggan &amp; Kendaraan</h1>
        <p class="text-slate-500 text-sm mt-1">
            Mobil bekas dipindah setelah STNK atas nama pemilik baru dicek. Riwayat servis dan nota lama tetap milik
            pemilik lama.
        </p>
    </header>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
        aria-labelledby="judul-tabel-pelanggan">
        <header class="p-5 sm:p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:items-end justify-between gap-3">
            <div>
                <h2 id="judul-tabel-pelanggan" class="text-lg font-bold text-[#1F3864]">Daftar Pelanggan</h2>
                <p class="text-xs text-slate-500 mt-0.5">Cari dengan nama, no HP, email, atau plat nomor</p>
            </div>
            <form method="get" action="{{ route('admin.pelanggan.index') }}" class="flex items-center gap-2 text-sm"
                role="search">
                <label for="cari-pelanggan" class="sr-only">Cari pelanggan</label>
                <input type="search" id="cari-pelanggan" name="q" value="{{ $pencarian }}" maxlength="100"
                    placeholder="Cari nama, HP, email, atau plat…"
                    class="flex-1 lg:w-72 px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-700 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864]">
                <button type="submit"
                    class="px-3 py-2 bg-[#1F3864] text-white rounded-lg font-semibold hover:bg-[#152747] transition-colors cursor-pointer whitespace-nowrap">
                    Cari
                </button>
                @if ($pencarian)
                    <a href="{{ route('admin.pelanggan.index') }}"
                        class="px-3 py-2 bg-white text-slate-600 border border-slate-300 rounded-lg font-semibold hover:bg-slate-100 transition-colors whitespace-nowrap">
                        Reset
                    </a>
                @endif
            </form>
        </header>

        @if ($pelanggan->isEmpty())
            <div class="py-14 px-6 text-center">
                <p class="text-sm font-bold text-slate-700">
                    {{ $pencarian ? "Pelanggan \"{$pencarian}\" tidak ditemukan" : 'Belum ada pelanggan terdaftar' }}
                </p>
                <p class="text-xs text-slate-500 mt-1">
                    {{ $pencarian ? 'Periksa ejaan atau cari dengan plat nomor.' : 'Pelanggan mendaftar lewat aplikasi mobile.' }}
                </p>
            </div>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($pelanggan as $p)
                    <li class="p-5 sm:px-6 flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                        <div class="min-w-0">
                            <p class="font-bold text-[#1F3864]">{{ $p->nama }}</p>
                            <p class="text-xs text-slate-500 mt-0.5">{{ $p->user?->email }} · {{ $p->no_hp }}</p>
                            @if ($p->mobil->isEmpty())
                                <p class="text-xs text-slate-400 italic mt-2">Belum punya mobil terdaftar</p>
                            @else
                                <ul class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($p->mobil as $m)
                                        <li class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
                                            <span class="font-bold text-slate-800">{{ $m->plat_nomor }}</span>
                                            <span class="text-slate-500">{{ trim($m->merk.' '.$m->tipe) }}</span>
                                            @can('kelola-panel')
                                                @if ($m->pesanan_aktif > 0)
                                                    <span class="text-amber-700" title="Mobil dengan pesanan aktif tidak bisa dipindah">
                                                        Pesanan aktif
                                                    </span>
                                                @else
                                                    <button type="button"
                                                        class="btn-pindah-mobil font-semibold text-[#1F3864] underline underline-offset-2 hover:text-[#E5A919] cursor-pointer"
                                                        data-url="{{ route('admin.mobil.pindah', $m) }}"
                                                        data-plat="{{ $m->plat_nomor }}"
                                                        data-mobil="{{ trim($m->merk.' '.$m->tipe) }}"
                                                        data-pemilik="{{ $p->nama }}"
                                                        data-id-pemilik="{{ $p->id_pelanggan }}">
                                                        Pindah Pemilik
                                                    </button>
                                                @endif
                                            @endcan
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                        @can('kelola-panel')
                            <button type="button"
                                class="btn-reset-password shrink-0 self-start px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-100 cursor-pointer"
                                data-url="{{ route('admin.pelanggan.reset-password', $p) }}"
                                data-nama="{{ $p->nama }}">
                                Reset Password
                            </button>
                        @endcan
                    </li>
                @endforeach
            </ul>
            <x-navigasi-halaman :paginator="$pelanggan" satuan="pelanggan" label="Navigasi halaman pelanggan" />
        @endif
    </section>

    <x-slot:modal>
        @can('kelola-panel')
            @php
                $daftarPemilikBaru = $pilihanPelanggan->map(fn ($p) => [
                    'id' => $p->id_pelanggan,
                    'nama' => $p->nama,
                    'no_hp' => $p->no_hp,
                ])->values();
            @endphp
            <script type="application/json" id="data-pelanggan-pindah">@json($daftarPemilikBaru)</script>
            @include('pelanggan.modal-pindah-mobil')
            @include('pelanggan.modal-reset-password')
        @endcan
    </x-slot:modal>

</x-layout-admin>
