<!-- ================== TABEL MANAJEMEN SLOT JADWAL ================== -->
<section id="tabel-kelola-slot" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden space-y-4">
    <header class="section-header p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-lg font-bold text-[#1F3864]">Daftar Slot Jadwal Servis</h2>
            <p class="text-xs text-slate-500 mt-0.5">Daftar kuota dan ketersediaan slot per hari operasional bengkel</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="text-xs text-slate-500 font-medium hidden sm:inline">Catatan:</span>
            <span class="text-xs text-slate-600 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200 font-mono hidden sm:inline">
                Menutup slot ≠ menghapus data
            </span>
        </div>
    </header>

    <div class="overflow-x-auto">
        <table class="tabel-slot w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50/75 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200/80">
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">ID / Tanggal</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Jam Operasional</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Kuota</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Booking</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Sisa Kuota</th>
                    <th scope="col" class="py-3.5 px-4 whitespace-nowrap">Status</th>
                    <th scope="col" class="py-3.5 px-4 text-right whitespace-nowrap">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
                @forelse ($slot as $s)
                    @php
                        $sisa = $s->sisa_kuota;
                        $ditutup = $s->status === 'ditutup';
                        $penuh = $sisa === 0;
                        // Penuh = kondisi terisi, bukan status tersimpan.
                        $label = $ditutup ? 'Ditutup' : ($penuh ? 'Penuh' : 'Dibuka');
                        $badge = match (true) {
                            $ditutup => 'bg-slate-100 text-slate-600 border-slate-200',
                            $penuh => 'bg-amber-50 text-amber-700 border-amber-200',
                            default => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        };
                        $dot = match (true) {
                            $ditutup => 'bg-slate-400',
                            $penuh => 'bg-amber-500',
                            default => 'bg-emerald-500 animate-pulse',
                        };
                        $sisaBadge = match (true) {
                            $sisa === 0 => 'bg-rose-50 text-rose-700 border-rose-200',
                            $sisa === 1 => 'bg-amber-50 text-amber-700 border-amber-200',
                            default => 'bg-blue-50 text-[#1F3864] border-blue-200',
                        };
                        // Slot dengan pesanan aktif tidak boleh dihapus — datanya
                        // dipakai riwayat pesanan. Tutup saja lewat modal edit.
                        $punyaPesananAktif = $s->pesanan()
                            ->whereIn('status', [
                                \App\Models\Pesanan::STATUS_MENUNGGU,
                                \App\Models\Pesanan::STATUS_DITERIMA,
                                \App\Models\Pesanan::STATUS_DIKERJAKAN,
                            ])
                            ->exists();
                    @endphp
                    <tr class="{{ $ditutup ? 'bg-slate-50/80 hover:bg-slate-100/70 opacity-75' : 'hover:bg-slate-50/60' }} transition-colors">
                        <td class="py-4 px-4 whitespace-nowrap">
                            <div class="flex flex-col">
                                <span class="text-xs text-slate-400 font-mono">SLOT-{{ $s->tanggal->format('Ymd') }}-{{ str_pad($s->id_slot, 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="font-bold text-[#1F3864]">{{ $s->tanggal->translatedFormat('l, d M Y') }}</span>
                            </div>
                        </td>
                        <td class="py-4 px-4 text-slate-700">
                            <div class="inline-flex items-center gap-1.5 font-semibold text-[#1F3864]">
                                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                <time datetime="{{ substr($s->jam_mulai, 0, 5) }}">{{ substr($s->jam_mulai, 0, 5) }}</time>
                                &ndash;
                                <time datetime="{{ substr($s->jam_selesai, 0, 5) }}">{{ substr($s->jam_selesai, 0, 5) }}</time>
                            </div>
                        </td>
                        <td class="py-4 px-4 text-slate-800 font-semibold whitespace-nowrap">{{ $s->kapasitas }} Mobil</td>
                        <td class="py-4 px-4 text-slate-800 font-semibold whitespace-nowrap">{{ $s->terisi }} Mobil</td>
                        <td class="py-4 px-4">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold border {{ $sisaBadge }}">
                                {{ $sisa }}
                            </span>
                        </td>
                        <td class="py-4 px-4">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold border {{ $badge }}">
                                <span class="w-2 h-2 rounded-full {{ $dot }}"></span>
                                {{ $label }}
                            </span>
                        </td>
                        <td class="py-4 px-4 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                @can('kelola-panel')
                                <button type="button"
                                    class="btn-edit-slot inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-lg bg-slate-100 text-slate-700 hover:bg-[#1F3864] hover:text-white transition-all shadow-sm cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#1F3864]"
                                    title="Edit Kuota Slot" aria-label="Edit Kuota Slot"
                                    data-id="{{ $s->id_slot }}"
                                    data-tanggal="{{ $s->tanggal->format('Y-m-d') }}"
                                    data-jam-mulai="{{ substr($s->jam_mulai, 0, 5) }}"
                                    data-jam-selesai="{{ substr($s->jam_selesai, 0, 5) }}"
                                    data-kuota="{{ $s->kapasitas }}"
                                    data-terisi="{{ $s->terisi }}"
                                    data-status="{{ $ditutup ? 'ditutup' : 'dibuka' }}"
                                    data-url="{{ route('admin.slot.update', $s) }}">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                                    </svg>
                                    <span>Edit</span>
                                </button>
                                @endcan
                                {{-- Slot tidak bisa dihapus: jadwal digenerate
                                     otomatis system. Buka/tutup lewat tombol Edit. --}}
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="py-12 px-6 text-center">
                            <p class="text-sm font-semibold text-slate-600">Belum ada slot pada periode ini</p>
                            <p class="text-xs text-slate-500 mt-1">
                                Jadwal digenerate otomatis system tiap 00:00 WIB. Ubah jumlah & durasi slot pada env (TEMPLATE_JADWAL_HARIAN, TEMPLATE_DURASI_MENIT), lalu jalankan <code class="font-mono">php artisan slot:buat-otomatis</code>.
                            </p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
