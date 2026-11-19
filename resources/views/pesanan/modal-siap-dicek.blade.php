{{-- Tes akhir wajib sebelum kendaraan diserahkan; status berubah Dikerjakan -> Siap Dicek. --}}
@php
    $timAktif = $pesanan->pengerjaan
        ->filter(fn ($tugas) => $tugas->dilepas_at === null && $tugas->mekanik?->aktif);
    $idPenanggungJawab = $timAktif
        ->first(fn ($tugas) => $tugas->peran === \App\Models\Pengerjaan::PERAN_PENANGGUNG_JAWAB)
        ?->id_mekanik;
@endphp

<div id="modal-siap-dicek"
    class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0"
    aria-labelledby="modal-siap-dicek-title" role="dialog" aria-modal="true">
    <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95"
        id="modal-siap-dicek-card">

        <div class="bg-[#1F3864] text-white px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-[#E5A919] text-[#1F3864] flex items-center justify-center font-bold shadow-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                </div>
                <div>
                    <h3 id="modal-siap-dicek-title" class="font-bold text-base text-white tracking-tight">
                        Tes Akhir Sebelum Siap Dicek
                    </h3>
                    <p class="text-xs text-slate-300 font-normal">
                        Kendaraan {{ $pesanan->kode_pesanan }} akan diserahkan ke pelanggan.
                    </p>
                </div>
            </div>
            <button type="button"
                class="btn-close-siap-dicek text-slate-300 hover:text-white hover:bg-white/10 p-1.5 rounded-lg transition-colors focus:outline-none"
                aria-label="Tutup popup">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form id="form-siap-dicek" action="{{ route('admin.pesanan.selesai', $pesanan) }}" method="post"
            data-method="patch" class="p-6 space-y-4">
            @csrf

            <div>
                <label for="siap-dicek-mekanik" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">
                    Mekanik Penguji <span class="text-rose-500">*</span>
                </label>
                @if ($timAktif->isEmpty())
                    <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                        Belum ada mekanik aktif di tim. Tambahkan mekanik lewat bagian Penugasan Mekanik.
                    </p>
                @else
                    <select id="siap-dicek-mekanik" name="id_mekanik" required
                        class="w-full text-xs sm:text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] font-semibold shadow-sm">
                        <option value="">Pilih mekanik penguji</option>
                        @foreach ($timAktif as $tugas)
                            <option value="{{ $tugas->id_mekanik }}" @selected($tugas->id_mekanik === $idPenanggungJawab)>
                                {{ $tugas->mekanik?->nama }}
                                {{ $tugas->penanggungJawab() ? '(penanggung jawab)' : '(pembantu)' }}
                            </option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="space-y-2.5">
                <label class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer">
                    <input type="checkbox" id="siap-keluhan-teratasi" name="keluhan_teratasi" value="1" required
                        class="mt-0.5 w-4 h-4 rounded border-slate-300 text-[#1F3864] focus:ring-[#1F3864]">
                    <span>
                        <span class="block text-sm font-semibold text-slate-800">Keluhan awal sudah teratasi</span>
                        <span class="block text-xs text-slate-500 mt-0.5">Keluhan pelanggan: {{ $pesanan->keluhan }}</span>
                    </span>
                </label>

                <label class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer">
                    <input type="checkbox" id="siap-uji-jalan" name="uji_jalan" value="1" required
                        class="mt-0.5 w-4 h-4 rounded border-slate-300 text-[#1F3864] focus:ring-[#1F3864]">
                    <span class="block text-sm font-semibold text-slate-800">Uji jalan sudah dilakukan</span>
                </label>

                <label class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer">
                    <input type="checkbox" id="siap-cek-keselamatan" name="cek_keselamatan" value="1" required
                        class="mt-0.5 w-4 h-4 rounded border-slate-300 text-[#1F3864] focus:ring-[#1F3864]">
                    <span class="block text-sm font-semibold text-slate-800">Pemeriksaan keselamatan sudah dicek</span>
                </label>
            </div>

            <div>
                <label for="siap-catatan" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">
                    Catatan Hasil Tes <span class="text-rose-500">*</span>
                </label>
                <textarea id="siap-catatan" name="catatan" rows="3" required minlength="10" maxlength="255"
                    placeholder="Contoh: Keluhan getaran sudah hilang setelah ganti busi."
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white shadow-sm resize-none"></textarea>
                <p class="text-[11px] text-slate-500 mt-1">Minimal 10 karakter; catatan dikirim ke pelanggan.</p>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button"
                    class="btn-cancel-siap-dicek px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
                    Batal
                </button>
                <button type="submit" @disabled($timAktif->isEmpty())
                    class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg inline-flex items-center gap-2 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                    Tandai Siap Dicek
                </button>
            </div>
        </form>

    </div>
</div>
