<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description"
        content="Data Mekanik Bengkel PMM AutoCare - Sistem Informasi Pelayanan dan Penjadwalan Servis Mobil">
    {{-- Token CSRF untuk permintaan fetch dari resources/js/app.js --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Data Mekanik — PMM AutoCare</title>

    <!-- Google Font: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400;1,600&display=swap"
        rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body
    class="bg-slate-50 text-slate-800 antialiased font-sans min-h-screen flex flex-col selection:bg-[#E5A919]/30 selection:text-[#1F3864]">

    {{-- Header Bar --}}
    @include('dashboard.header')

    <div class="max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 flex-1 flex flex-col lg:flex-row gap-6">

        {{-- Navigasi Samping (blueprint komponen) --}}
        <x-sidebar :jumlah-menunggu="$jumlahMenunggu ?? 0">
            <x-slot:info>
                <x-sidebar-info judul="Tanpa Akun Login">
                    Mekanik tidak login ke sistem. Admin mencatat penugasan dan progres atas nama mereka.
                </x-sidebar-info>
            </x-slot:info>
        </x-sidebar>

        <main id="main-content" class="flex-1 space-y-6 min-w-0">

            {{-- Header Halaman --}}
            <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Data Mekanik Bengkel</h1>
                <p class="text-slate-500 text-sm mt-1">
                    Mekanik tidak memiliki akun login — seluruh penugasan dan progres dicatat oleh admin
                    berdasarkan laporan lisan di lokasi.
                </p>
            </header>

            {{-- Ringkasan --}}
            <section aria-labelledby="judul-ringkasan-mekanik">
                <h2 id="judul-ringkasan-mekanik" class="sr-only">Ringkasan mekanik</h2>
                <ul class="grid grid-cols-1 sm:grid-cols-3 gap-4 list-none p-0 m-0">
                    <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 border-l-4 border-l-[#1F3864]">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Mekanik</h3>
                        <p class="text-2xl font-extrabold text-[#1F3864] tracking-tight mt-2">
                            {{ $ringkasan['total_mekanik'] }}
                        </p>
                        <span class="text-xs text-slate-500 mt-1 block">Terdaftar di bengkel</span>
                    </li>
                    <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 border-l-4 border-l-emerald-500">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Mekanik Aktif</h3>
                        <p class="text-2xl font-extrabold text-emerald-600 tracking-tight mt-2">
                            {{ $ringkasan['aktif'] }}
                        </p>
                        <span class="text-xs text-slate-500 mt-1 block">Siap ditugaskan</span>
                    </li>
                    <li class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 border-l-4 border-l-[#E5A919]">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Sedang Bertugas</h3>
                        <p class="text-2xl font-extrabold text-[#E5A919] tracking-tight mt-2">
                            {{ $ringkasan['bertugas'] }}
                        </p>
                        <span class="text-xs text-slate-500 mt-1 block">Mengerjakan pesanan</span>
                    </li>
                </ul>
            </section>

            {{-- Daftar mekanik --}}
            <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden"
                aria-labelledby="judul-daftar-mekanik">
                <header class="p-5 sm:p-6 border-b border-slate-100">
                    <h2 id="judul-daftar-mekanik" class="text-lg font-bold text-[#1F3864]">Daftar Mekanik</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Ketersediaan dan keahlian spesialisasi mekanik bengkel
                    </p>
                </header>

                @if ($mekanik->isEmpty())
                    <div class="py-14 px-6 text-center">
                        <p class="text-sm font-bold text-slate-700">Belum ada data mekanik</p>
                        <p class="text-xs text-slate-500 mt-1">
                            Tambahkan data mekanik agar pesanan dapat ditugaskan.
                        </p>
                    </div>
                @else
                    <ul class="divide-y divide-slate-100 list-none p-0 m-0">
                        @foreach ($mekanik as $m)
                            @php $bertugas = $m->tugas_berjalan > 0; @endphp
                            <li class="p-5 sm:p-6 hover:bg-slate-50/60 transition-colors">
                                <div class="flex flex-wrap items-start justify-between gap-4">
                                    <div class="flex items-start gap-4 min-w-0">
                                        <div
                                            class="w-12 h-12 rounded-xl bg-[#1F3864] text-[#E5A919] flex items-center justify-center font-bold shrink-0">
                                            {{ Str::of($m->nama)->substr(0, 2)->upper() }}
                                        </div>
                                        <div class="min-w-0">
                                            <h3 class="font-bold text-[#1F3864]">{{ $m->nama }}</h3>
                                            <p class="text-xs text-slate-500 mt-0.5">
                                                Spesialis
                                                <span class="font-semibold text-slate-700">
                                                    {{ ucfirst($m->spesialis) }}
                                                </span>
                                            </p>
                                            @if ($m->no_hp)
                                                <p class="text-xs text-slate-500 mt-0.5">{{ $m->no_hp }}</p>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        {{-- Status ketersediaan --}}
                                        <span
                                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border {{ $bertugas ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' }}">
                                            <span
                                                class="w-1.5 h-1.5 rounded-full {{ $bertugas ? 'bg-blue-500 animate-pulse' : 'bg-emerald-500' }}"></span>
                                            {{ $bertugas ? 'Bertugas' : 'Tersedia' }}
                                        </span>

                                        {{-- Status aktif/nonaktif --}}
                                        @if (! $m->aktif)
                                            <span
                                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-slate-100 text-slate-600 border-slate-200">
                                                Nonaktif
                                            </span>
                                        @endif
                                    </div>
                                </div>

                                <dl class="grid grid-cols-2 sm:grid-cols-3 gap-3 mt-4 pt-4 border-t border-slate-100 text-xs">
                                    <div>
                                        <dt class="font-semibold text-slate-400 uppercase tracking-wide">Tugas Berjalan
                                        </dt>
                                        <dd class="text-slate-800 font-bold mt-0.5">{{ $m->tugas_berjalan }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-semibold text-slate-400 uppercase tracking-wide">Total
                                            Penugasan</dt>
                                        <dd class="text-slate-800 font-bold mt-0.5">{{ $m->total_penugasan }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-semibold text-slate-400 uppercase tracking-wide">Ketersediaan
                                        </dt>
                                        <dd class="text-slate-800 font-bold mt-0.5">
                                            {{ $bertugas ? 'Sedang mengerjakan' : 'Dapat ditugaskan' }}
                                        </dd>
                                    </div>
                                </dl>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

        </main>
    </div>

    {{-- Popup / Alert Global --}}
    @include('popup.alert')

    {{-- Footer --}}
    @include('dashboard.footer')

</body>

</html>
