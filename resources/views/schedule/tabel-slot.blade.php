<!-- ================== TABEL MANAJEMEN SLOT JADWAL ================== -->
<section id="tabel-kelola-slot" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden space-y-4">
    <header class="section-header p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-lg font-bold text-[#1F3864]">Daftar Slot Jadwal Servis</h2>
            <p class="text-xs text-slate-500 mt-0.5">Daftar kuota dan ketersediaan slot per hari operasional bengkel</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="text-xs text-slate-500 font-medium">Catatan:</span>
            <span class="text-xs text-slate-600 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200 font-mono">
                Menutup slot ≠ menghapus data
            </span>
        </div>
    </header>

    <div class="overflow-x-auto">
        <table class="tabel-slot w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                    <th scope="col" class="py-3.5 px-6">ID / Tanggal</th>
                    <th scope="col" class="py-3.5 px-6">Jam Operasional</th>
                    <th scope="col" class="py-3.5 px-6">Kapasitas Kuota</th>
                    <th scope="col" class="py-3.5 px-6">Terisi (Booking)</th>
                    <th scope="col" class="py-3.5 px-6">Sisa Kuota</th>
                    <th scope="col" class="py-3.5 px-6">Status Slot</th>
                    <th scope="col" class="py-3.5 px-6 text-right">Aksi Admin</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
                
                <!-- SLOT 1 -->
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="py-4 px-6">
                        <div class="flex flex-col">
                            <span class="text-xs text-slate-400 font-mono">SLOT-20260916-01</span>
                            <span class="font-bold text-[#1F3864]">Rabu, 16 Sep 2026</span>
                        </div>
                    </td>
                    <td class="py-4 px-6 text-slate-700">
                        <div class="inline-flex items-center gap-1.5 font-semibold text-[#1F3864]">
                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <time datetime="08:00">08:00</time> – <time datetime="10:00">10:00</time>
                        </div>
                    </td>
                    <td class="py-4 px-6 text-slate-800 font-semibold">3 Mobil</td>
                    <td class="py-4 px-6 text-slate-800 font-semibold">2 Mobil</td>
                    <td class="py-4 px-6">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold bg-blue-50 text-[#1F3864] border border-blue-200">
                            1 Sisa Slot
                        </span>
                    </td>
                    <td class="py-4 px-6">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            Dibuka
                        </span>
                    </td>
                    <td class="py-4 px-6 text-right space-x-1.5">
                        <!-- Edit Button (Pencil Icon) -->
                        <button type="button"
                            class="btn-edit-slot inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all shadow-sm cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#1F3864]"
                            title="Edit Kuota Slot" aria-label="Edit Kuota Slot"
                            data-id="1" data-tanggal="2026-09-16" data-jam="08:00 - 10:00" data-kuota="3" data-terisi="2" data-status="dibuka">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                            </svg>
                            <span>Edit</span>
                        </button>
                        <!-- Tutup / Delete Button (Trash Icon) -->
                        <button type="button"
                            class="btn-toggle-slot inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all shadow-sm cursor-pointer focus:outline-none focus:ring-2 focus:ring-rose-500"
                            title="Tutup Slot" aria-label="Tutup Slot"
                            data-id="1" data-status="dibuka">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                            </svg>
                            <span>Tutup</span>
                        </button>
                    </td>
                </tr>

                <!-- SLOT 2 -->
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="py-4 px-6">
                        <div class="flex flex-col">
                            <span class="text-xs text-slate-400 font-mono">SLOT-20260916-02</span>
                            <span class="font-bold text-[#1F3864]">Rabu, 16 Sep 2026</span>
                        </div>
                    </td>
                    <td class="py-4 px-6 text-slate-700">
                        <div class="inline-flex items-center gap-1.5 font-semibold text-[#1F3864]">
                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <time datetime="10:00">10:00</time> – <time datetime="12:00">12:00</time>
                        </div>
                    </td>
                    <td class="py-4 px-6 text-slate-800 font-semibold">3 Mobil</td>
                    <td class="py-4 px-6 text-slate-800 font-semibold">3 Mobil</td>
                    <td class="py-4 px-6">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                            0 (Penuh)
                        </span>
                    </td>
                    <td class="py-4 px-6">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                            Penuh
                        </span>
                    </td>
                    <td class="py-4 px-6 text-right space-x-1.5">
                        <!-- Edit Button (Pencil Icon) -->
                        <button type="button"
                            class="btn-edit-slot inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all shadow-sm cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#1F3864]"
                            title="Edit Kuota Slot" aria-label="Edit Kuota Slot"
                            data-id="2" data-tanggal="2026-09-16" data-jam="10:00 - 12:00" data-kuota="3" data-terisi="3" data-status="penuh">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                            </svg>
                            <span>Edit</span>
                        </button>
                        <!-- Tutup / Delete Button (Trash Icon) -->
                        <button type="button"
                            class="btn-toggle-slot inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all shadow-sm cursor-pointer focus:outline-none focus:ring-2 focus:ring-rose-500"
                            title="Tutup Slot" aria-label="Tutup Slot"
                            data-id="2" data-status="penuh">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                            </svg>
                            <span>Tutup</span>
                        </button>
                    </td>
                </tr>

                <!-- SLOT 3 -->
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="py-4 px-6">
                        <div class="flex flex-col">
                            <span class="text-xs text-slate-400 font-mono">SLOT-20260916-03</span>
                            <span class="font-bold text-[#1F3864]">Rabu, 16 Sep 2026</span>
                        </div>
                    </td>
                    <td class="py-4 px-6 text-slate-700">
                        <div class="inline-flex items-center gap-1.5 font-semibold text-[#1F3864]">
                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <time datetime="13:00">13:00</time> – <time datetime="15:00">15:00</time>
                        </div>
                    </td>
                    <td class="py-4 px-6 text-slate-800 font-semibold">3 Mobil</td>
                    <td class="py-4 px-6 text-slate-800 font-semibold">0 Mobil</td>
                    <td class="py-4 px-6">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            3 Sisa Slot
                        </span>
                    </td>
                    <td class="py-4 px-6">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            Dibuka
                        </span>
                    </td>
                    <td class="py-4 px-6 text-right space-x-1.5">
                        <!-- Edit Button (Pencil Icon) -->
                        <button type="button"
                            class="btn-edit-slot inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-100 text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all shadow-sm cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#1F3864]"
                            title="Edit Kuota Slot" aria-label="Edit Kuota Slot"
                            data-id="3" data-tanggal="2026-09-16" data-jam="13:00 - 15:00" data-kuota="3" data-terisi="0" data-status="dibuka">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                            </svg>
                            <span>Edit</span>
                        </button>
                        <!-- Tutup / Delete Button (Trash Icon) -->
                        <button type="button"
                            class="btn-toggle-slot inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition-all shadow-sm cursor-pointer focus:outline-none focus:ring-2 focus:ring-rose-500"
                            title="Tutup Slot" aria-label="Tutup Slot"
                            data-id="3" data-status="dibuka">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                            </svg>
                            <span>Tutup</span>
                        </button>
                    </td>
                </tr>

                <!-- SLOT 4 (DITUTUP) -->
                <tr class="bg-slate-50/80 hover:bg-slate-100/70 transition-colors opacity-75">
                    <td class="py-4 px-6">
                        <div class="flex flex-col">
                            <span class="text-xs text-slate-400 font-mono">SLOT-20260916-04</span>
                            <span class="font-bold text-slate-700">Rabu, 16 Sep 2026</span>
                        </div>
                    </td>
                    <td class="py-4 px-6 text-slate-700">
                        <div class="inline-flex items-center gap-1.5 font-semibold text-slate-600">
                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <time datetime="15:00">15:00</time> – <time datetime="17:00">17:00</time>
                        </div>
                    </td>
                    <td class="py-4 px-6 text-slate-600 font-semibold">3 Mobil</td>
                    <td class="py-4 px-6 text-slate-600 font-semibold">0 Mobil</td>
                    <td class="py-4 px-6">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold bg-slate-200 text-slate-700">
                            Non-aktif
                        </span>
                    </td>
                    <td class="py-4 px-6">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-slate-200 text-slate-700 border border-slate-300">
                            <span class="w-2 h-2 rounded-full bg-slate-500"></span>
                            Ditutup (Off)
                        </span>
                    </td>
                    <td class="py-4 px-6 text-right space-x-1.5">
                        <!-- Edit Button (Pencil Icon) -->
                        <button type="button"
                            class="btn-edit-slot inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-slate-200 text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all shadow-sm cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#1F3864]"
                            title="Edit Kuota Slot" aria-label="Edit Kuota Slot"
                            data-id="4" data-tanggal="2026-09-16" data-jam="15:00 - 17:00" data-kuota="3" data-terisi="0" data-status="ditutup">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                            </svg>
                            <span>Edit</span>
                        </button>
                        <!-- Buka Kembali Button (Checkmark Icon) -->
                        <button type="button"
                            class="btn-toggle-slot inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-emerald-600 text-white hover:bg-emerald-700 transition-all shadow-sm cursor-pointer focus:outline-none focus:ring-2 focus:ring-emerald-500"
                            title="Buka Kembali Slot" aria-label="Buka Kembali Slot"
                            data-id="4" data-status="ditutup">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            <span>Buka</span>
                        </button>
                    </td>
                </tr>

            </tbody>
        </table>
    </div>
</section>
