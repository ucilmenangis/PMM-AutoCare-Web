<x-layout-admin title="Dashboard Admin" description="Dashboard Admin PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        @php($sekarang = \App\Support\WaktuBisnis::sekarang())
        <x-sidebar-info judul="Waktu Server">
            {{ $sekarang->translatedFormat('l, j F Y, H:i') }} WIB
        </x-sidebar-info>
    </x-slot:info>

    @include('dashboard.page-header')

    @include('dashboard.perlu-tindakan')

    @include('dashboard.komisi-sparepart')

    @include('dashboard.ringkasan')

    @include('dashboard.grafik')

    @include('dashboard.jadwal-booking')

    @can('kelola-panel')
        @if ($menungguKedatangan->isNotEmpty())
            <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden" aria-labelledby="judul-menunggu-kedatangan">
                <header class="p-5 sm:p-6 border-b border-slate-100">
                    <h2 id="judul-menunggu-kedatangan" class="text-lg font-bold text-[#1F3864]">Menunggu Kedatangan</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Tekan Mobil Datang saat mobil masuk bengkel.</p>
                </header>
                <ul class="divide-y divide-slate-100">
                    @foreach ($menungguKedatangan as $pesanan)
                        <li class="px-5 sm:px-6 py-3 flex items-center justify-between gap-3">
                            <a href="{{ route('admin.pesanan.show', $pesanan) }}" class="text-sm text-slate-700 hover:text-[#1F3864]">
                                <span class="font-bold text-[#1F3864]">{{ $pesanan->kode_pesanan }}</span> · {{ $pesanan->pelanggan?->nama }}
                            </a>
                            <button type="button"
                                class="btn-mobil-datang inline-flex items-center gap-1.5 h-9 px-3 shrink-0 rounded-xl bg-[#1F3864] hover:bg-[#16294a] text-white text-xs font-semibold whitespace-nowrap transition-all shadow-sm cursor-pointer"
                                data-url="{{ route('admin.pesanan.datang', $pesanan) }}" data-kode="{{ $pesanan->kode_pesanan }}">
                                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path
                                        d="M18.92 6.01C18.72 5.42 18.16 5 17.5 5h-11c-.66 0-1.21.42-1.42 1.01L3 12v8c0 .55.45 1 1 1h1c.55 0 1-.45 1-1v-1h12v1c0 .55.45 1 1 1h1c.55 0 1-.45 1-1v-8l-2.08-5.99zM6.5 16c-.83 0-1.5-.67-1.5-1.5S5.67 13 6.5 13s1.5.67 1.5 1.5S7.33 16 6.5 16zm11 0c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5zM5 11l1.5-4.5h11L19 11H5z" />
                                </svg>
                                <span>Mobil Datang</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endcan

    @include('dashboard.pesanan-masuk')

    @include('dashboard.penugasan-mekanik')

    <x-slot:modal>
        @include('dashboard.modal-proses')
    </x-slot:modal>

</x-layout-admin>
