<section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-5 sm:p-6 space-y-4"
    aria-labelledby="judul-pengerjaan">
    <header class="border-b border-slate-100 pb-4">
        <h2 id="judul-pengerjaan" class="text-lg font-bold text-[#1F3864]">Penugasan Mekanik</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            1–{{ \App\Models\Pengerjaan::MEKANIK_PER_MOBIL_MAKS }} mekanik per mobil: satu penanggung jawab dan pembantu.
            Tanpa akun login, penugasan dicatat atas nama admin.
        </p>
    </header>

    @if (! empty($mekanikTidakTersedia))
        <p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2">
            Mekanik yang sedang bertugas atau bentrok jadwal tidak dapat dipilih.
        </p>
    @endif

    @if ($pesanan->pengerjaan->isEmpty())
        <div class="text-center py-8">
            <div class="w-12 h-12 mx-auto rounded-xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                </svg>
            </div>
            <p class="text-sm font-semibold text-slate-600">Belum ada mekanik yang ditugaskan</p>
            <p class="text-xs text-slate-500 mt-1">
                @if ($pesanan->status === 'menunggu')
                    Terima lewat tombol <strong>Proses Pesanan</strong> di atas untuk menugaskan mekanik.
                @else
                    Tidak ada penugasan mekanik (mis. ditolak atau dibatalkan).
                @endif
            </p>
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($pesanan->pengerjaan as $tugas)
                @php
                    $dilepas = $tugas->dilepas_at !== null;
                    $berjalan = ! $dilepas && $tugas->waktu_selesai === null;
                @endphp
                <li class="rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div
                                class="w-10 h-10 rounded-xl bg-[#1F3864] text-[#E5A919] flex items-center justify-center font-bold text-sm shrink-0">
                                {{ Str::of($tugas->mekanik?->nama ?? '?')->substr(0, 2)->upper() }}
                            </div>
                            <div>
                                <p class="font-bold text-[#1F3864]">
                                    {{ $tugas->mekanik?->nama ?? '—' }}
                                    <span class="ml-1 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $tugas->penanggungJawab() ? 'bg-[#1F3864]/10 text-[#1F3864] border-[#1F3864]/20' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                        {{ $tugas->penanggungJawab() ? 'Penanggung jawab' : 'Pembantu' }}
                                    </span>
                                </p>
                                <p class="text-xs text-slate-500">
                                    Keahlian
                                    <span class="font-medium text-slate-700">
                                        {{ $tugas->mekanik?->labelKeahlian() ?: '—' }}
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border {{ $dilepas ? 'bg-slate-100 text-slate-500 border-slate-200' : ($berjalan ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200') }}">
                                <span
                                    class="w-1.5 h-1.5 rounded-full {{ $dilepas ? 'bg-slate-400' : ($berjalan ? 'bg-blue-500 animate-pulse' : 'bg-emerald-500') }}"></span>
                                {{ $dilepas ? 'Dilepas' : ($berjalan ? 'Bertugas' : 'Pengerjaan Selesai') }}
                            </span>
                            @if ($bolehUbahTim && ! $dilepas && ! $tugas->penanggungJawab())
                                <button type="button"
                                    class="btn-lepas-mekanik px-3 py-1 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all cursor-pointer"
                                    data-nama="{{ $tugas->mekanik?->nama }}"
                                    data-url="{{ route('admin.pesanan.mekanik.destroy', [$pesanan, $tugas->id_pengerjaan]) }}">
                                    Lepas
                                </button>
                            @endif
                        </div>
                    </div>

                    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-3 pt-3 border-t border-slate-200/70 text-xs">
                        <div>
                            <dt class="font-semibold text-slate-400 uppercase tracking-wide">Mulai</dt>
                            <dd class="text-slate-700 mt-0.5">
                                {{ $tugas->waktu_mulai ? \App\Support\WaktuBisnis::tampil($tugas->waktu_mulai)->translatedFormat('d M Y, H:i') : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-400 uppercase tracking-wide">Selesai</dt>
                            <dd class="text-slate-700 mt-0.5">
                                {{ $tugas->waktu_selesai ? \App\Support\WaktuBisnis::tampil($tugas->waktu_selesai)->translatedFormat('d M Y, H:i') : 'Belum selesai' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-400 uppercase tracking-wide">Dicatat Oleh</dt>
                            <dd class="text-slate-700 mt-0.5">{{ $tugas->dicatatOleh?->name ?? '—' }}</dd>
                        </div>
                    </dl>

                    @if ($tugas->catatan)
                        <p class="text-xs text-slate-600 mt-3 pt-3 border-t border-slate-200/70 leading-relaxed">
                            <span class="font-semibold text-slate-500">Catatan:</span> {{ $tugas->catatan }}
                        </p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @php
        $idTim = $pesanan->pengerjaan->whereNull('dilepas_at')->pluck('id_mekanik');
        $calonPembantu = $daftarMekanik->whereNotIn('id_mekanik', $idTim);
        $idPenanggungJawab = $pesanan->pengerjaan
            ->whereNull('dilepas_at')
            ->firstWhere('peran', \App\Models\Pengerjaan::PERAN_PENANGGUNG_JAWAB)?->id_mekanik;
        $calonPenanggungJawab = $daftarMekanik->where('id_mekanik', '!=', $idPenanggungJawab);
    @endphp
    @if ($bolehUbahTim && $idTim->count() < \App\Models\Pengerjaan::MEKANIK_PER_MOBIL_MAKS && $calonPembantu->isNotEmpty())
        <form id="form-tambah-pembantu" action="{{ route('admin.pesanan.mekanik.store', $pesanan) }}" method="post"
            class="bg-slate-50/75 border border-slate-200 rounded-xl p-4 flex flex-wrap items-end gap-3">
            @csrf
            <div class="flex-1 min-w-48">
                <label for="tambah-pembantu" class="block text-xs font-semibold text-slate-600 mb-1.5">Tambah mekanik pembantu</label>
                <select id="tambah-pembantu" name="id_mekanik" required
                    class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] font-semibold shadow-sm">
                    <option value="">Pilih Mekanik</option>
                    @foreach ($calonPembantu as $mekanik)
                        @php $alasanSibuk = $mekanikTidakTersedia[$mekanik->id_mekanik] ?? null; @endphp
                        <option value="{{ $mekanik->id_mekanik }}" @disabled($alasanSibuk !== null)>
                            {{ $mekanik->nama }}, {{ $mekanik->labelKeahlian() ?: 'belum ada keahlian' }}{{ $alasanSibuk ? ' — '.$alasanSibuk : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <button type="submit"
                class="px-4 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white font-bold text-xs sm:text-sm transition-all shadow-md cursor-pointer">
                Tambah ke Tim
            </button>
        </form>
    @endif

    @if ($bolehUbahTim && $idPenanggungJawab !== null && $calonPenanggungJawab->isNotEmpty())
        {{-- Alih tugas: penanggung jawab sakit atau dipindah. Pembantu di tim boleh dinaikkan. --}}
        <form id="form-ganti-penanggung-jawab" action="{{ route('admin.pesanan.mekanik.penanggung-jawab', $pesanan) }}"
            method="post" data-method="put"
            class="bg-slate-50/75 border border-slate-200 rounded-xl p-4 flex flex-wrap items-end gap-3">
            @csrf
            <div class="flex-1 min-w-48">
                <label for="ganti-penanggung-jawab" class="block text-xs font-semibold text-slate-600 mb-1.5">
                    Ganti penanggung jawab (misalnya mekanik sakit)
                </label>
                <select id="ganti-penanggung-jawab" name="id_mekanik" required
                    class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] font-semibold shadow-sm">
                    <option value="">Pilih Penanggung Jawab Baru</option>
                    @foreach ($calonPenanggungJawab as $mekanik)
                        @php $alasanSibuk = $mekanikTidakTersedia[$mekanik->id_mekanik] ?? null; @endphp
                        <option value="{{ $mekanik->id_mekanik }}" @disabled($alasanSibuk !== null)>
                            {{ $mekanik->nama }}{{ $idTim->contains($mekanik->id_mekanik) ? ' (pembantu di tim ini)' : '' }}{{ $alasanSibuk ? ' — '.$alasanSibuk : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <button type="submit"
                class="px-4 py-2.5 rounded-xl border border-[#1F3864] text-[#1F3864] hover:bg-[#1F3864] hover:text-white font-bold text-xs sm:text-sm transition-all cursor-pointer">
                Ganti Penanggung Jawab
            </button>
        </form>
    @endif
</section>
