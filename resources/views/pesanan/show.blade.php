<x-layout-admin :title="'Detail ' . $pesanan->kode_pesanan . ' | PMM AutoCare'"
    description="Detail Pesanan Servis PMM AutoCare - Sistem Informasi Pelayanan dan Penjadwalan Servis Mobil"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <x-slot:extra>
        <x-sidebar-filter-status :aktif="$pesanan->status" />
    </x-slot:extra>

    @include('pesanan.detail-header')
    @include('pesanan.detail-ringkasan')
    @include('pesanan.detail-rincian-biaya')
    @include('pesanan.detail-sparepart')
    @include('pesanan.detail-pengerjaan')
    @include('pesanan.detail-riwayat')

    <x-slot:modal>
        @include('dashboard.modal-proses')
        @if (in_array($pesanan->status, ['diterima', 'dikerjakan']) && $pesanan->target_selesai_at)
            @include('pesanan.modal-reschedule')
        @endif
        @if ($pesanan->status === \App\Models\Pesanan::STATUS_DIKERJAKAN)
            @include('pesanan.modal-siap-dicek')
        @endif
        @if ($pesanan->status === \App\Models\Pesanan::STATUS_SIAP_DICEK)
            @include('pesanan.modal-cek-bermasalah')
        @endif
        @if ($pesanan->id_pesanan_asal !== null && ! $pesanan->bukan_garansi
            && in_array($pesanan->status, ['diterima', 'dikerjakan'], true))
            @include('pesanan.modal-bukan-garansi')
        @endif
        @if ($pesanan->dapatBerhenti())
            @include('pesanan.modal-berhenti')
        @endif
        @if ($bolehTinjauTagihan ?? false)
            @include('pesanan.modal-tandai-ditanggung')
        @endif
    </x-slot:modal>

</x-layout-admin>
