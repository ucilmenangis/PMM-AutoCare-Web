{{-- ================== MODAL JADWALKAN ULANG DEADLINE (PRD § 7.4) ==================
      Hanya untuk pesanan aktif (diterima/dikerjakan) yang sudah punya deadline.
      Target baru WAJIB lebih besar dari deadline lama (keputusan PO no.6) dan
      alasan WAJIB diisi — pelanggan melihatnya di aplikasi mobile. --}}
<div id="modal-reschedule" class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0"
    aria-labelledby="modal-reschedule-title" role="dialog" aria-modal="true">
    <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95"
        id="modal-reschedule-card">

        {{-- Modal Header --}}
        <div class="bg-[#1F3864] text-white px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-[#E5A919] text-[#1F3864] flex items-center justify-center font-bold shadow-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                    </svg>
                </div>
                <div>
                    <h3 id="modal-reschedule-title" class="font-bold text-base text-white tracking-tight">
                        Jadwalkan Ulang Deadline
                    </h3>
                    <p class="text-xs text-slate-300 font-normal">
                        <span id="reschedule-kode" class="font-semibold text-[#E5A919]">—</span> —
                        target saat ini <span id="reschedule-target-sekarang" class="font-semibold text-white">—</span>
                    </p>
                </div>
            </div>
            <button type="button" id="btn-close-reschedule"
                class="text-slate-300 hover:text-white hover:bg-white/10 p-1.5 rounded-lg transition-colors focus:outline-none"
                aria-label="Tutup popup">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        {{-- Modal Body --}}
        <form id="form-reschedule" action="{{ route('admin.pesanan.reschedule', $pesanan) }}" method="post" class="p-6 space-y-5">
            @csrf
            <input type="hidden" name="expected_deadline_version" id="reschedule-versi" value="">

            <div class="bg-amber-50/70 p-4 rounded-xl border border-amber-200/80 space-y-3">
                <div class="flex items-center gap-2 text-amber-800 font-bold text-xs uppercase tracking-wider">
                    <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <span>Target Selesai Baru</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="reschedule-target" class="block text-xs text-slate-600 font-medium mb-1">
                            Target Selesai <span class="text-rose-500">*</span>
                        </label>
                        <input type="datetime-local" id="reschedule-target" name="target_selesai_at" required
                            class="w-full text-xs sm:text-sm bg-white border border-amber-300 rounded-xl p-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500 font-semibold shadow-sm">
                        <p class="text-[11px] text-amber-700 mt-1">
                            Wajib lebih lambat dari target lama.
                        </p>
                    </div>

                    <div>
                        <label for="reschedule-ambang" class="block text-xs text-slate-600 font-medium mb-1">
                            Ambang Merah (menit)
                        </label>
                        <input type="number" id="reschedule-ambang" name="red_threshold_minutes"
                            min="0" max="1440" value="30"
                            class="w-full text-xs sm:text-sm bg-white border border-amber-300 rounded-xl p-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500 font-semibold shadow-sm">
                        <p class="text-[11px] text-slate-500 mt-1">
                            Peringatan muncul saat sisa waktu mencapai angka ini.
                        </p>
                    </div>
                </div>
            </div>

            <div>
                <label for="reschedule-alasan" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">
                    Alasan Penjadwalan Ulang <span class="text-rose-500">*</span>
                </label>
                <textarea id="reschedule-alasan" name="alasan" rows="3" required maxlength="500"
                    placeholder="Contoh: Menunggu sparepart yang kompatibel / Antrean mekanik padat…"
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white shadow-sm resize-none"></textarea>
                <p class="text-[11px] text-slate-500 mt-1 leading-relaxed">
                    Alasan ini dikirim ke aplikasi mobile pelanggan bersama notifikasi
                    penundaan, dan tercatat di riwayat deadline untuk keperluan audit.
                </p>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button"
                    class="btn-cancel-reschedule px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
                    Batal
                </button>
                <button type="submit"
                    class="px-5 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg inline-flex items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                    </svg>
                    Jadwalkan Ulang
                </button>
            </div>
        </form>

    </div>
</div>
