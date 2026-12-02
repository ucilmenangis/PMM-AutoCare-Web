@php
    $kosong = ['nama' => '', 'no_hp' => '', 'alamat' => '', 'catatan' => ''];
@endphp

<x-layout-admin title="Pemasok | PMM AutoCare"
    description="Master pemasok sparepart"
    :jumlah-menunggu="$jumlahMenunggu ?? 0">

    <header class="page-header bg-white rounded-2xl p-6 shadow-sm border border-slate-200/80">
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1F3864] tracking-tight">Pemasok</h1>
        <p class="text-slate-500 text-sm mt-1">Tempat bengkel membeli sparepart.</p>
    </header>

    @if (session('sukses'))
        <p class="text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3">{{ session('sukses') }}</p>
    @endif
    @if (session('gagal'))
        <p class="text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3">{{ session('gagal') }}</p>
    @endif
    @if ($errors->any())
        <ul class="text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3 space-y-1">
            @foreach ($errors->all() as $pesan)
                <li>{{ $pesan }}</li>
            @endforeach
        </ul>
    @endif

    <section class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200/80 space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <form method="GET" action="{{ route('admin.pemasok.index') }}" class="flex gap-2">
                <input type="search" name="q" value="{{ $pencarian }}" placeholder="Cari nama atau no HP"
                    class="text-sm bg-slate-50 border border-slate-200 rounded-xl px-3 py-2">
                <button type="submit"
                    class="px-4 py-2 rounded-xl bg-[#1F3864] text-white text-sm font-semibold">Cari</button>
            </form>

            @can('kelola-panel')
                <details class="w-full sm:w-auto">
                    <summary class="cursor-pointer px-4 py-2 rounded-xl border border-[#1F3864] text-[#1F3864] text-sm font-semibold text-center">
                        Tambah pemasok
                    </summary>
                    <form method="POST" action="{{ route('admin.pemasok.store') }}"
                        class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                        @csrf
                        <input type="text" name="nama" required minlength="3" maxlength="100" placeholder="Nama pemasok"
                            class="text-sm bg-white border border-slate-200 rounded-lg px-3 py-2">
                        <input type="text" name="no_hp" inputmode="numeric" placeholder="No HP (opsional)"
                            class="text-sm bg-white border border-slate-200 rounded-lg px-3 py-2">
                        <input type="text" name="alamat" maxlength="255" placeholder="Alamat (opsional)"
                            class="text-sm bg-white border border-slate-200 rounded-lg px-3 py-2 sm:col-span-2">
                        <input type="text" name="catatan" maxlength="255" placeholder="Catatan (opsional)"
                            class="text-sm bg-white border border-slate-200 rounded-lg px-3 py-2 sm:col-span-2">
                        <button type="submit"
                            class="sm:col-span-2 justify-self-start px-4 py-2 rounded-lg bg-[#1F3864] text-white text-sm font-semibold">
                            Simpan pemasok
                        </button>
                    </form>
                </details>
            @endcan
        </div>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider">
                        <th class="py-3 px-4">Nama</th>
                        <th class="py-3 px-4">No HP</th>
                        <th class="py-3 px-4">Alamat</th>
                        <th class="py-3 px-4 text-center">Pembelian</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    @forelse ($pemasok as $item)
                        <tr>
                            <td class="py-3 px-4 font-semibold text-slate-800">{{ $item->nama }}</td>
                            <td class="py-3 px-4">{{ $item->no_hp ?: '-' }}</td>
                            <td class="py-3 px-4 text-slate-600">{{ $item->alamat ?: '-' }}</td>
                            <td class="py-3 px-4 text-center">{{ $item->pembelian_count }}</td>
                            <td class="py-3 px-4 text-center">
                                <span class="inline-flex px-2.5 py-0.5 rounded-md text-xs font-semibold border {{ $item->aktif ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200' }}">
                                    {{ $item->aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="py-3 px-4">
                                @can('kelola-panel')
                                    <div class="flex flex-wrap items-center justify-center gap-2">
                                        <details>
                                            <summary class="cursor-pointer text-xs font-semibold text-[#1F3864]">Ubah</summary>
                                            <form method="POST" action="{{ route('admin.pemasok.update', $item) }}"
                                                class="mt-2 grid grid-cols-1 gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3 w-64">
                                                @csrf
                                                @method('PUT')
                                                <input type="text" name="nama" value="{{ $item->nama }}" required minlength="3" maxlength="100"
                                                    class="text-sm bg-white border border-slate-200 rounded-lg px-3 py-2">
                                                <input type="text" name="no_hp" value="{{ $item->no_hp }}" placeholder="No HP"
                                                    class="text-sm bg-white border border-slate-200 rounded-lg px-3 py-2">
                                                <input type="text" name="alamat" value="{{ $item->alamat }}" maxlength="255" placeholder="Alamat"
                                                    class="text-sm bg-white border border-slate-200 rounded-lg px-3 py-2">
                                                <input type="text" name="catatan" value="{{ $item->catatan }}" maxlength="255" placeholder="Catatan"
                                                    class="text-sm bg-white border border-slate-200 rounded-lg px-3 py-2">
                                                <button type="submit"
                                                    class="px-3 py-1.5 rounded-lg bg-[#1F3864] text-white text-xs font-semibold">Simpan</button>
                                            </form>
                                        </details>

                                        <form method="POST" action="{{ route('admin.pemasok.toggle', $item) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="text-xs font-semibold text-slate-600 hover:underline">
                                                {{ $item->aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>

                                        <form method="POST" action="{{ route('admin.pemasok.destroy', $item) }}"
                                            onsubmit="return confirm('Hapus pemasok {{ $item->nama }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus</button>
                                        </form>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 px-6 text-center text-sm font-semibold text-slate-600">
                                Belum ada pemasok
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100">{{ $pemasok->links() }}</div>
    </section>
</x-layout-admin>
