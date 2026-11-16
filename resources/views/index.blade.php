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
                            <button type="button" class="btn-mobil-datang inline-flex items-center h-9 px-3 rounded-xl border border-slate-300 text-xs font-semibold text-[#1F3864] hover:bg-slate-50 cursor-pointer shrink-0"
                                data-url="{{ route('admin.pesanan.datang', $pesanan) }}" data-kode="{{ $pesanan->kode_pesanan }}">Mobil Datang</button>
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
