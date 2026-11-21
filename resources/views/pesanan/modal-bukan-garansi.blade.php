{{-- Tandai keluhan garansi bukan garansi: jasa kembali ditagih normal. --}}
<div id="modal-bukan-garansi" class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0" role="dialog" aria-modal="true" aria-labelledby="judul-bukan-garansi">
    <div id="modal-bukan-garansi-card" class="bg-white w-full max-w-md rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
        <div class="bg-[#1F3864] text-white px-6 py-4">
            <h3 id="judul-bukan-garansi" class="font-bold text-base">Bukan Garansi</h3>
            <p class="text-xs text-slate-300 mt-0.5">Jasa dihitung ulang ke harga normal dan wajib disetujui pelanggan.</p>
        </div>

        <form id="form-bukan-garansi" action="{{ route('admin.pesanan.bukan-garansi', $pesanan) }}" method="post" class="p-6 space-y-4">
            @csrf
            <div>
                <label for="bukan-garansi-alasan" class="block text-xs font-semibold text-slate-600 mb-1.5">
                    Alasan bukan garansi <span class="text-rose-500">*</span>
                </label>
                <textarea id="bukan-garansi-alasan" name="alasan" rows="3" required minlength="10" maxlength="255"
                    placeholder="Contoh: Keluhan berbeda dan kerusakan karena pemakaian."
                    class="w-full text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1F3864] resize-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-3">
                <button type="button" class="btn-cancel-bukan-garansi px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100">
                    Batal
                </button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs sm:text-sm shadow-md">
                    Tandai Bukan Garansi
                </button>
            </div>
        </form>
    </div>
</div>
