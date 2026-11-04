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

    @include('pelanggan.tabel-pelanggan')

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
