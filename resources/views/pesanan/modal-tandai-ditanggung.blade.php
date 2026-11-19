{{-- Satu modal untuk jasa dan sparepart; target dipilih lewat data-url tombol baris. --}}
<div id="modal-tandai-ditanggung"
    class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0"
    aria-labelledby="modal-tandai-ditanggung-title" role="dialog" aria-modal="true">
    <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95"
        id="modal-tandai-ditanggung-card">

        <div class="bg-[#1F3864] text-white px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-[#E5A919] text-[#1F3864] flex items-center justify-center font-bold shadow-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V6m0 12v-2">
                        </path>
                    </svg>
                </div>
                <div>
                    <h3 id="modal-tandai-ditanggung-title" class="font-bold text-base text-white tracking-tight">
                        Tanggung Bengkel
                    </h3>
                    <p id="tandai-ditanggung-nama" class="text-xs text-slate-300 font-normal">—</p>
                </div>
            </div>
            <button type="button"
                class="btn-close-tandai-ditanggung text-slate-300 hover:text-white hover:bg-white/10 p-1.5 rounded-lg transition-colors focus:outline-none"
                aria-label="Tutup popup">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form id="form-tandai-ditanggung" method="post" data-method="patch" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="ditanggung" id="tandai-ditanggung-nilai" value="1">

            <div>
                <label for="tandai-ditanggung-alasan" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">
                    Alasan <span class="text-rose-500">*</span>
                </label>
                <textarea id="tandai-ditanggung-alasan" name="alasan" rows="3" minlength="10" maxlength="255"
                    placeholder="Contoh: Kerusakan muncul lagi setelah servis ulang."
                    class="w-full text-xs sm:text-sm bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white shadow-sm resize-none"></textarea>
                <p class="text-[11px] text-slate-500 mt-1">Minimal 10 karakter; alasan tampil di rincian biaya.</p>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button"
                    class="btn-cancel-tandai-ditanggung px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
                    Batal
                </button>
                <button type="submit"
                    class="px-5 py-2.5 rounded-xl bg-[#1F3864] hover:bg-[#152747] text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg cursor-pointer">
                    Simpan
                </button>
            </div>
        </form>

    </div>
</div>
