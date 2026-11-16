<x-layout-admin title="Dashboard Admin" description="Dashboard Admin PMM AutoCare"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:info>
        @php($sekarang = \App\Support\WaktuBisnis::sekarang())
        <x-sidebar-info judul="Waktu Server">
            {{ $sekarang->translatedFormat('l, j F Y, H:i') }} WIB
        </x-sidebar-info>
    </x-slot:info>

    @include('dashboard.page-header')

    @include('dashboard.ringkasan')

    @include('dashboard.jadwal-booking')

    @can('kelola-panel')
        @if ($menungguKedatangan->isNotEmpty())
            <section class="bg-white rounded-xl border p-5 space-y-3">
                <h2 class="font-bold text-lg">Menunggu Kedatangan</h2>
                @foreach ($menungguKedatangan as $pesanan)
                    <div class="flex items-center justify-between gap-3">
                        <a href="{{ route('admin.pesanan.show', $pesanan) }}">{{ $pesanan->kode_pesanan }} · {{ $pesanan->pelanggan?->nama }}</a>
                        <button type="button" class="btn-mobil-datang px-4 py-2 rounded-xl border font-semibold"
                            data-url="{{ route('admin.pesanan.datang', $pesanan) }}" data-kode="{{ $pesanan->kode_pesanan }}">Mobil Datang</button>
                    </div>
                @endforeach
            </section>
        @endif
    @endcan

    @include('dashboard.pesanan-masuk')

    @include('dashboard.penugasan-mekanik')

    <x-slot:modal>
        @include('dashboard.modal-proses')
    </x-slot:modal>

</x-layout-admin>
