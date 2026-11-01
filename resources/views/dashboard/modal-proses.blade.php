<!-- ================== POPUP / MODAL TERIMA & TOLAK PESANAN ================== -->
<div id="modal-proses-pesanan" class="fixed inset-0 m-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm transition-all duration-200 hidden opacity-0" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <!-- Outer Modal Card -->
    {{-- Tinggi kartu dibatasi layar dan isinya bisa di-scroll, supaya tombol Terima selalu terjangkau di layar pendek. --}}
    <div class="bg-white w-full max-w-lg max-h-[calc(100dvh-2rem)] flex flex-col rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200 scale-95" id="modal-card">

        <!-- Modal Header -->
        <div class="bg-[#1F3864] text-white px-6 py-4 flex items-center justify-between shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-[#E5A919] text-[#1F3864] flex items-center justify-center font-bold shadow-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div>
                    <h3 id="modal-title" class="font-bold text-base text-white tracking-tight">Proses Pesanan</h3>
                    <p class="text-xs text-slate-300 font-normal">
                        <span id="modal-pesanan-kode" class="font-semibold text-[#E5A919]">PMM-20260916-001</span> — <span id="modal-pesanan-pelanggan">Budi Santoso</span>
                    </p>
                </div>
            </div>
            <button type="button" id="btn-close-modal" class="text-slate-300 hover:text-white hover:bg-white/10 p-1.5 rounded-lg transition-colors focus:outline-none" aria-label="Tutup popup">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <!-- Modal Body -->
        <div class="p-6 space-y-5 overflow-y-auto">
            <!-- Select Keputusan / Aksi: Terima Atau Tolak -->
            <div>
                <label for="select-aksi-pesanan" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">
                    Pilih Keputusan Admin <span class="text-rose-500">*</span>
                </label>
                <div class="relative">
                    <select id="select-aksi-pesanan" class="w-full text-sm font-semibold bg-slate-50 border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] focus:bg-white transition-all appearance-none cursor-pointer">
                        <option value="terima" selected>✅ Terima Pesanan (Tugaskan Mekanik)</option>
                        <option value="tolak">❌ Tolak Pesanan (Beri Alasan)</option>
                    </select>
                    <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </div>
                </div>
            </div>

            <!-- Panel 1: Content untuk Terima Pesanan (Pemilihan Mekanik) -->
            {{-- action diisi dari JS (data-terima-url pada tombol) agar sesuai
                 pesanan yang dipilih; nilai default di bawah hanya jaga-jaga. --}}
            <form id="form-terima-modal" action="#" method="post" class="space-y-4">
                @csrf
                <input type="hidden" name="id_pesanan" id="input-terima-id-pesanan" value="">

                <div class="bg-emerald-50/70 p-4 rounded-xl border border-emerald-200/80 space-y-3">
                    <div class="flex items-center gap-2 text-emerald-800 font-bold text-xs uppercase tracking-wider">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                        <span>Penugasan Mekanik</span>
                    </div>
                    <label for="select-mekanik-modal" class="block text-xs text-emerald-900 font-medium">
                        Penanggung jawab (wajib):
                    </label>
                    <select id="select-mekanik-modal" name="id_mekanik" required
                        class="w-full text-xs sm:text-sm bg-white border border-emerald-300 rounded-xl p-2.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 font-semibold shadow-sm">
                        <option value="">— Pilih Penanggung Jawab —</option>
                        @forelse ($daftarMekanik as $mekanik)
                            @php
                                $labelMekanik = $mekanik->nama.' — (Keahlian '.($mekanik->labelKeahlian() ?: 'belum ada').')';
                            @endphp
                            {{-- Tanda "Cocok" ditambahkan JS saat modal dibuka, sesuai kategori layanan pesanan. --}}
                            <option value="{{ $mekanik->id_mekanik }}" data-label="{{ $labelMekanik }}"
                                data-keahlian="{{ $mekanik->keahlian->pluck('keahlian')->implode(',') }}">
                                {{ $labelMekanik }}
                            </option>
                        @empty
                            <option value="" disabled>Belum ada mekanik aktif — tambahkan dulu di menu Mekanik</option>
                        @endforelse
                    </select>

                    @if ($daftarMekanik->count() > 1)
                        {{-- Daftar mekanik bengkel kecil (2 sampai 6 orang), jadi kotak centang cukup. --}}
                        <fieldset id="pembantu-mekanik-modal"
                            data-maks="{{ \App\Models\Pengerjaan::MEKANIK_PER_MOBIL_MAKS - 1 }}">
                            <legend class="block text-xs text-emerald-900 font-medium mb-1.5">
                                Mekanik pembantu (opsional, maksimal {{ \App\Models\Pengerjaan::MEKANIK_PER_MOBIL_MAKS - 1 }}):
                            </legend>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                @foreach ($daftarMekanik as $mekanik)
                                    <label data-keahlian="{{ $mekanik->keahlian->pluck('keahlian')->implode(',') }}"
                                        class="flex items-center gap-2 text-xs text-slate-700 bg-white border border-emerald-200 rounded-lg px-2.5 py-2 cursor-pointer has-[:disabled]:opacity-50 has-[:disabled]:cursor-not-allowed">
                                        <input type="checkbox" name="id_mekanik_pembantu[]" value="{{ $mekanik->id_mekanik }}"
                                            class="cek-pembantu rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500">
                                        <span class="font-semibold truncate">{{ $mekanik->nama }}</span>
                                        <span class="tanda-cocok hidden ml-auto shrink-0 whitespace-nowrap rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[10px] font-semibold"></span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                </div>

                {{-- Penetapan deadline servis (PRD fitur deadline § 7.3).
                     Admin mengisi DURASI menit, bukan tanggal: bengkel tidak
                     menetapkan selesai di hari lain. Nilai awalnya saran dari
                     total estimasi layanan dan sekaligus jadi batas maksimal,
                     lalu boleh dikosongkan untuk menerima tanpa deadline. --}}
                @php
                    $durasiMaks = \App\Services\DeadlineService::DURASI_MAKS;
                @endphp

                <div class="bg-[#1F3864]/5 p-4 rounded-xl border border-[#1F3864]/15 space-y-3">
                    <div class="flex items-center gap-2 text-[#1F3864] font-bold text-xs uppercase tracking-wider">
                        <svg class="w-4 h-4 text-[#E5A919]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span>Perkiraan Selesai Servis</span>
                    </div>

                    {{-- Satu-satunya sumber plafon ada di wrapper ini (data-*).
                         JS membaca dari sini, bukan dari tiap input. --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" id="terima-durasi-wrap"
                        data-durasi-max="{{ $durasiMaks }}"
                        data-jam-max="{{ intdiv($durasiMaks, 60) }}"
                        data-business-timezone="{{ config('app.business_timezone') }}">
                        <div>
                            <label for="terima-durasi-jam" class="block text-xs text-slate-600 font-medium mb-1">
                                Perkiraan Selesai (jam : menit)
                            </label>
                            {{-- JJ : MM terpisah; hidden `durasi_target_menit`
                                 yang benar-benar dikirim ke server. --}}
                            <div class="flex items-center gap-1.5">
                                <input type="number" id="terima-durasi-jam" min="0"
                                    max="{{ intdiv($durasiMaks, 60) }}" value="0"
                                    placeholder="JJ" inputmode="numeric"
                                    class="w-full text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] font-bold tabular-nums shadow-sm text-center">
                                <span class="font-bold text-slate-400 shrink-0" aria-hidden="true">:</span>
                                <input type="number" id="terima-durasi-menit" min="0" max="60"
                                    value="45" placeholder="MM" inputmode="numeric"
                                    class="w-full text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] font-bold tabular-nums shadow-sm text-center">
                            </div>
                            <input type="hidden" id="terima-durasi-total" name="durasi_target_menit" value="45">
                            <p class="text-[11px] text-slate-500 mt-1" id="terima-saran-info">
                                Saran dari estimasi layanan akan muncul di sini.
                            </p>
                            <p class="text-[11px] font-semibold text-[#1F3864] mt-1" id="terima-selesai-preview">
                                Perkiraan selesai: —
                            </p>
                        </div>

                        <div>
                            <label for="terima-ambang-merah" class="block text-xs text-slate-600 font-medium mb-1">
                                Ambang Merah (menit)
                            </label>
                            <input type="number" id="terima-ambang-merah" name="red_threshold_minutes"
                                min="1" max="{{ \App\Services\DeadlineService::THRESHOLD_MAKS }}" value="30"
                                inputmode="numeric"
                                class="w-full text-sm bg-white border border-slate-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#1F3864] font-bold tabular-nums shadow-sm text-center">
                            <p class="text-[11px] text-slate-500 mt-1">
                                Peringatan muncul saat sisa waktu mencapai angka ini.
                                Tidak boleh melebihi perkiraan selesai.
                            </p>
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-600 leading-relaxed">
                        Maksimal <strong>{{ intdiv($durasiMaks, 60) }} jam</strong> — isi kolom jam
                        (0–{{ intdiv($durasiMaks, 60) }}) dan menit (0–60).
                        Boleh <strong>dikosongkan</strong> — pesanan tetap diterima, hanya saja aplikasi
                        mobile belum menampilkan hitungan waktu.
                    </p>
                </div>


                <div class="flex items-center justify-end gap-3 pt-2">
                    <button type="button" class="btn-cancel-modal px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg inline-flex items-center gap-2 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                        Terima &amp; Tugaskan
                    </button>
                </div>
            </form>

            <!-- Panel 2: Content untuk Tolak Pesanan (Alasan Penolakan) -->
            {{-- action diisi dari JS (data-tolak-url pada tombol). --}}
            <form id="form-tolak-modal" action="#" method="post" class="space-y-4 hidden">
                @csrf
                <input type="hidden" name="id_pesanan" id="input-tolak-id-pesanan" value="">

                <div class="bg-rose-50/70 p-4 rounded-xl border border-rose-200/80 space-y-3">
                    <div class="flex items-center gap-2 text-rose-800 font-bold text-xs uppercase tracking-wider">
                        <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                        </svg>
                        <span>Alasan Penolakan Pesanan</span>
                    </div>
                    <label for="alasan-penolakan-modal" class="block text-xs text-rose-900 font-medium">
                        Berikan penjelasan mengapa pesanan ini ditolak (akan dikirimkan ke aplikasi mobile pelanggan):
                    </label>
                    <textarea id="alasan-penolakan-modal" name="keterangan" rows="3" required
                        placeholder="Contoh: Slot kuota jam ini sudah penuh / Bengkel sedang dalam pemeliharaan suku cadang..."
                        class="w-full text-xs sm:text-sm bg-white border border-rose-300 rounded-xl p-3 text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500 shadow-sm resize-none"></textarea>
                </div>

                <div class="flex items-center justify-end gap-3 pt-2">
                    <button type="button" class="btn-cancel-modal px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold hover:bg-slate-100 transition-colors">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs sm:text-sm transition-all shadow-md hover:shadow-lg inline-flex items-center gap-2 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                        Tolak Pesanan
                    </button>
                </div>
            </form>

        </div>

    </div>
</div>
