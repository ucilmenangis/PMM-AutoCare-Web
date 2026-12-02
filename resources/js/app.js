/**
 * PMM AutoCare: interaktivitas dashboard admin (modal pesanan, slot, master data, pencarian).
 * Notifikasi memakai `PMMAlert`; bila partial alert belum di-include, jatuh ke dialog browser.
 */

document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('btn-toggle-password');
    const passwordInput = document.getElementById('password');
    const eyeShow = document.getElementById('icon-eye-show');
    const eyeHide = document.getElementById('icon-eye-hide');

    if (toggleBtn && passwordInput) {
        toggleBtn.addEventListener('click', function () {
            const isPassword = passwordInput.type === 'password';
            passwordInput.type = isPassword ? 'text' : 'password';
            eyeShow.classList.toggle('hidden', isPassword);
            eyeHide.classList.toggle('hidden', !isPassword);
            const titleText = isPassword ? 'Sembunyikan password' : 'Tampilkan password';
            toggleBtn.setAttribute('title', titleText);
            toggleBtn.setAttribute('aria-label', titleText);
        });
    }
});

document.addEventListener('DOMContentLoaded', () => {

    /** Token CSRF dari <meta name="csrf-token">; tanpa token ini Laravel membalas 419. */
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    /**
     * Pembungkus aman ke PMMAlert dengan fallback dialog browser.
     */
    const notify = {
        success: (message, options) => callAlert('success', message, options),
        error: (message, options) => callAlert('error', message, options),
        warning: (message, options) => callAlert('warning', message, options),
        info: (message, options) => callAlert('info', message, options),
        confirm: (message, options) => {
            if (window.PMMAlert?.confirm) {
                return window.PMMAlert.confirm(message, options);
            }

            return Promise.resolve(window.confirm(message));
        },
    };

    function callAlert(variant, message, options) {
        if (window.PMMAlert?.[variant]) {
            window.PMMAlert[variant](message, options);

            return;
        }

        window.alert(message);
    }

    /** Muat ulang halaman setelah popup sempat terbaca pengguna.
     * @param {number} [delay] jeda sebelum reload (ms) */
    function reloadAfter(delay = 1100) {
        window.setTimeout(() => window.location.reload(), delay);
    }

    // 1. MODAL PROSES PESANAN (TERIMA / TOLAK)
    const modalPesanan = document.getElementById('modal-proses-pesanan');
    const modalCardPesanan = document.getElementById('modal-card');
    const btnCloseModalPesanan = document.getElementById('btn-close-modal');
    const btnsCancelModalPesanan = document.querySelectorAll('.btn-cancel-modal');

    const selectAksi = document.getElementById('select-aksi-pesanan');
    const formTerima = document.getElementById('form-terima-modal');
    const formTolak = document.getElementById('form-tolak-modal');

    const pesananKodeEl = document.getElementById('modal-pesanan-kode');
    const pesananPelangganEl = document.getElementById('modal-pesanan-pelanggan');
    const inputTerimaId = document.getElementById('input-terima-id-pesanan');
    const inputTolakId = document.getElementById('input-tolak-id-pesanan');

    // Jam mulai slot pesanan yang sedang diproses (ms epoch), 0 bila tanpa slot.
    let mulaiSlotMs = 0;

    // Mekanik yang sedang bertugas atau bentrok jadwal pada pesanan ini.
    let idSibuk = new Set();

    async function muatMekanikTidakTersedia(id) {
        const opsiPj = document.querySelectorAll('#select-mekanik-modal option[data-label]');
        const kotak = document.querySelectorAll('#pembantu-mekanik-modal .cek-pembantu');

        opsiPj.forEach((opsi) => {
            opsi.disabled = false;
            opsi.textContent = opsi.dataset.asli || opsi.dataset.label || opsi.textContent;
        });
        kotak.forEach((cek) => {
            cek.disabled = false;
            cek.closest('label')?.removeAttribute('title');
        });
        idSibuk = new Set();

        const pola = modalPesanan?.dataset.urlTidakTersedia || '';
        if (!pola || !id) return;

        try {
            const respons = await fetch(pola.replace('__ID__', id), {
                headers: { Accept: 'application/json' },
            });
            if (!respons.ok) return;

            const data = await respons.json();

            (data.data || []).forEach((item) => {
                const idMekanik = Number(item.id_mekanik);
                idSibuk.add(idMekanik);

                const opsi = document.querySelector(`#select-mekanik-modal option[value="${idMekanik}"]`);
                if (opsi) {
                    opsi.disabled = true;
                    opsi.textContent = `${opsi.dataset.asli || opsi.textContent} — ${item.alasan}`;
                }

                const cek = document.querySelector(`#pembantu-mekanik-modal .cek-pembantu[value="${idMekanik}"]`);
                if (cek) {
                    cek.checked = false;
                    cek.disabled = true;
                    cek.closest('label')?.setAttribute('title', item.alasan);
                }
            });

            // Pilihan sebelumnya bisa jadi sekarang sibuk; kosongkan supaya wajib pilih ulang.
            if (pilihPenanggungJawab?.selectedOptions[0]?.disabled) {
                pilihPenanggungJawab.value = '';
            }
            aturPilihanPembantu();
        } catch (err) {
            // Diamkan; validasi server tetap menolak mekanik yang bentrok.
            console.error('Gagal memuat mekanik yang tidak tersedia:', err);
        }
    }

    function openModalPesanan(data) {
        if (!modalPesanan) return;

        const { id, kode, pelanggan, terimaUrl, tolakUrl, estimasiMenit, mulaiSlot, kategori } = data;

        if (pesananKodeEl) pesananKodeEl.textContent = kode || `PMM-${id}`;
        if (pesananPelangganEl) pesananPelangganEl.textContent = pelanggan || 'Pelanggan';
        if (inputTerimaId) inputTerimaId.value = id;
        if (inputTolakId) inputTolakId.value = id;

        // URL aksi berasal dari route() di sisi server (bukan disusun di JS),
        // sehingga tetap benar apa pun bentuk kunci primernya.
        if (formTerima && terimaUrl) formTerima.action = terimaUrl;
        if (formTolak && tolakUrl) formTolak.action = tolakUrl;

        // Target awal = dasar proses + estimasi layanan, dipangkas ke plafon
        // 4 hari; admin tetap boleh mengubah karena estimasi bukan deadline final.
        mulaiSlotMs = mulaiSlot ? Date.parse(mulaiSlot) || 0 : 0;
        isiTargetSelesai(parseInt(estimasiMenit || '0', 10));

        // Centang pembantu dari pesanan sebelumnya tidak boleh terbawa.
        document.querySelectorAll('#pembantu-mekanik-modal .cek-pembantu').forEach(cek => { cek.checked = false; });
        aturPilihanPembantu();
        tandaiMekanikCocok(kategori);
        muatMekanikTidakTersedia(id);

        if (selectAksi) {
            selectAksi.value = 'terima';
            switchFormAksi('terima');
        }

        modalPesanan.classList.remove('hidden');
        setTimeout(() => {
            modalPesanan.classList.remove('opacity-0');
            modalPesanan.classList.add('opacity-100');
            if (modalCardPesanan) {
                modalCardPesanan.classList.remove('scale-95');
                modalCardPesanan.classList.add('scale-100');
            }
        }, 10);
    }

    /**
     * Tandai mekanik yang keahliannya sama dengan kategori layanan pesanan.
     * Hanya penanda: penugasan tetap bebas (rancangan multi-keahlian B4).
     */
    function tandaiMekanikCocok(kategoriCsv) {
        const kategori = (kategoriCsv || '').split(',').filter(Boolean);
        const judul = (k) => k.charAt(0).toUpperCase() + k.slice(1);
        const cocokDengan = (el) => (el.dataset.keahlian || '').split(',')
            .filter((k) => kategori.includes(k))
            .map(judul)
            .join(', ');

        document.querySelectorAll('#select-mekanik-modal option[data-label]').forEach((opsi) => {
            const cocok = cocokDengan(opsi);
            opsi.textContent = cocok ? `${opsi.dataset.label} · Cocok: ${cocok}` : opsi.dataset.label;
            // Simpan teks normal untuk dipulihkan saat modal dibuka lagi.
            opsi.dataset.asli = opsi.textContent;
        });

        document.querySelectorAll('#pembantu-mekanik-modal label[data-keahlian]').forEach((label) => {
            const tanda = label.querySelector('.tanda-cocok');
            if (!tanda) return;
            const cocok = cocokDengan(label);
            // Kotak centang sempit: cukup "Cocok", nama keahlian di tooltip.
            tanda.textContent = cocok ? 'Cocok' : '';
            tanda.title = cocok ? `Keahlian cocok: ${cocok}` : '';
            tanda.classList.toggle('hidden', !cocok);
        });
    }

    /**
     * Batas kolom deadline dibaca dari wrapper (data-*), bukan dari tiap
     * input, satu sumber kebenaran, diisi Blade dari DeadlineService.
     */
    const terimaDurasiWrap = document.getElementById('terima-durasi-wrap');
    const elTargetSelesai = document.getElementById('terima-target-selesai');
    const elAmbangMerah = document.getElementById('terima-ambang-merah');

    const MAKS_HARI_SELESAI = parseInt(terimaDurasiWrap?.dataset.maksHari || '4', 10);
    const ZONA_BISNIS = terimaDurasiWrap?.dataset.businessTimezone || 'Asia/Jakarta';
    // Batas asli ambang dibaca sekali, sebelum JS menimpa atribut `max`.
    const BATAS_AMBANG = parseInt(elAmbangMerah?.getAttribute('max') || '120', 10);

    /** Offset zona bisnis terhadap UTC dalam menit (mis. WIB = 420). */
    function offsetZonaMenit(waktu) {
        const nama = new Intl.DateTimeFormat('en-US', { timeZone: ZONA_BISNIS, timeZoneName: 'longOffset' })
            .formatToParts(waktu)
            .find((bagian) => bagian.type === 'timeZoneName')?.value || 'GMT+00:00';
        const cocok = /GMT([+-])(\d{2}):(\d{2})/.exec(nama);

        if (!cocok) return 0;

        const tanda = cocok[1] === '-' ? -1 : 1;

        return tanda * (parseInt(cocok[2], 10) * 60 + parseInt(cocok[3], 10));
    }

    /**
     * Nilai `datetime-local` (tanggal + jam, tanpa detik) dalam zona bisnis.
     * Dipakai untuk mengisi kolom dan atribut min/max.
     */
    function waktuLokal(ms) {
        const bagian = new Intl.DateTimeFormat('en-CA', {
            timeZone: ZONA_BISNIS,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).formatToParts(new Date(ms));

        const ambil = (tipe) => bagian.find((b) => b.type === tipe)?.value ?? '00';

        return `${ambil('year')}-${ambil('month')}-${ambil('day')}T${ambil('hour')}:${ambil('minute')}`;
    }

    /**
     * Kebalikan `waktuLokal`: `datetime-local` di zona bisnis → milidetik UTC.
     * Offset dihitung dua kali karena offset bisa berbeda di sekitar DST.
     */
    function waktuLokalKeMs(nilai) {
        const naif = Date.parse(`${nilai}:00Z`);
        const offset = offsetZonaMenit(new Date(naif));

        return naif - offset * 60000;
    }

    /**
     * Dasar hitung 4 hari: jam kedatangan slot bila mobil datang nanti,
     * atau saat ini, sama seperti aturan server.
     */
    function dasarProsesMs() {
        return mulaiSlotMs > Date.now() ? mulaiSlotMs : Date.now();
    }

    /** Batas paling akhir yang boleh dipilih (dasar proses + 4 hari). */
    function waktuMaksimal() {
        return dasarProsesMs() + MAKS_HARI_SELESAI * 86400000;
    }

    /**
     * Nilai di luar rentang diperbaiki: sebelum dasar proses → dasar proses,
     * melewati plafon 4 hari → plafon. Isian manual tetap dipangkas di sini.
     */
    function rapikanTargetSelesai() {
        if (!elTargetSelesai) return;

        const min = waktuLokal(dasarProsesMs());
        const maks = waktuLokal(waktuMaksimal());

        elTargetSelesai.min = min;
        elTargetSelesai.max = maks;

        if (!elTargetSelesai.value) {
            perbaruiBatasAmbang();

            return;
        }

        if (elTargetSelesai.value > maks) elTargetSelesai.value = maks;
        if (elTargetSelesai.value < min) elTargetSelesai.value = min;

        perbaruiBatasAmbang();
    }

    /** Ambang merah tidak boleh melebihi sisa menit sampai target terpilih. */
    function perbaruiBatasAmbang() {
        if (!elAmbangMerah) return;

        const nilai = elTargetSelesai?.value;
        const sisa = nilai ? Math.round((waktuLokalKeMs(nilai) - dasarProsesMs()) / 60000) : null;
        const batas = Math.min(sisa ?? BATAS_AMBANG, BATAS_AMBANG);

        elAmbangMerah.max = String(Math.max(1, batas));
    }

    /**
     * Keterangan satu baris: batas paling lambat, tanpa paragraf bantuan.
     */
    function perbaruiInfoTanggal() {
        const elInfo = document.getElementById('terima-saran-info');

        if (!elInfo) return;

        const label = new Intl.DateTimeFormat('id-ID', {
            timeZone: ZONA_BISNIS,
            day: 'numeric',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).format(new Date(waktuMaksimal()));

        elInfo.textContent = `Paling lambat ${label}.`;
    }

    /**
     * Isi target awal dari estimasi layanan (dasar proses + estimasi), dipangkas
     * ke plafon 4 hari. Tanpa estimasi, kolom dibiarkan kosong supaya admin tidak
     * tanpa sengaja menetapkan deadline. Estimasi bukan patokan wajib.
     * @param {number} estimasiMenit total estimasi layanan; 0 = belum ada saran
     */
    function isiTargetSelesai(estimasiMenit) {
        if (!elTargetSelesai) return;

        if (!estimasiMenit || estimasiMenit < 1) {
            elTargetSelesai.value = '';
            rapikanTargetSelesai();
            perbaruiInfoTanggal();

            return;
        }

        const menit = Math.min(estimasiMenit, MAKS_HARI_SELESAI * 1440);

        elTargetSelesai.value = waktuLokal(dasarProsesMs() + menit * 60000);
        rapikanTargetSelesai();
        perbaruiInfoTanggal();
    }

    if (elTargetSelesai) {
        elTargetSelesai.addEventListener('change', () => {
            rapikanTargetSelesai();
            perbaruiInfoTanggal();
        });
        elTargetSelesai.addEventListener('blur', rapikanTargetSelesai);
    }

    if (elAmbangMerah) {
        const pangkasAmbang = () => {
            const batas = parseInt(elAmbangMerah.max || String(BATAS_AMBANG), 10) || BATAS_AMBANG;
            const nilai = parseInt(elAmbangMerah.value, 10);

            if (!Number.isNaN(nilai)) {
                const dibatasi = Math.min(batas, Math.max(1, nilai));
                if (dibatasi !== nilai) elAmbangMerah.value = String(dibatasi);
            }
        };

        elAmbangMerah.addEventListener('input', pangkasAmbang);
        elAmbangMerah.addEventListener('blur', pangkasAmbang);
    }

    function closeModalPesanan() {
        if (!modalPesanan) return;

        modalPesanan.classList.remove('opacity-100');
        modalPesanan.classList.add('opacity-0');
        if (modalCardPesanan) {
            modalCardPesanan.classList.remove('scale-100');
            modalCardPesanan.classList.add('scale-95');
        }

        setTimeout(() => {
            modalPesanan.classList.add('hidden');
        }, 200);
    }

    function switchFormAksi(aksi) {
        if (aksi === 'terima') {
            formTerima?.classList.remove('hidden');
            formTolak?.classList.add('hidden');
        } else if (aksi === 'tolak') {
            formTolak?.classList.remove('hidden');
            formTerima?.classList.add('hidden');
        }
    }

    document.querySelectorAll('.btn-open-modal').forEach(btn => {
        btn.addEventListener('click', function () {
            const data = {
                id: this.dataset.id,
                kode: this.dataset.kode,
                pelanggan: this.dataset.pelanggan,
                mobil: this.dataset.mobil,
                terimaUrl: this.dataset.terimaUrl,
                tolakUrl: this.dataset.tolakUrl,
                estimasiMenit: this.dataset.estimasiMenit,
                mulaiSlot: this.dataset.mulaiSlot,
                kategori: this.dataset.kategori
            };
            openModalPesanan(data);
        });
    });

    if (selectAksi) {
        selectAksi.addEventListener('change', function () {
            switchFormAksi(this.value);
        });
    }

    if (btnCloseModalPesanan) btnCloseModalPesanan.addEventListener('click', closeModalPesanan);
    btnsCancelModalPesanan.forEach(btn => btn.addEventListener('click', closeModalPesanan));

    if (modalPesanan) {
        modalPesanan.addEventListener('click', (e) => {
            if (e.target === modalPesanan) closeModalPesanan();
        });
    }

    // 2. MODAL SLOT (EDIT SLOT) — slot digenerate otomatis oleh command
    // `slot:buat-otomatis` (00:00 WIB); admin hanya mengedit kuota, jam & status.

    const modalEditSlot = document.getElementById('modal-edit-slot');
    const modalEditCard = document.getElementById('modal-edit-card');
    const btnsCloseEditSlot = document.querySelectorAll('.btn-close-edit-slot');
    const formEditSlot = document.getElementById('form-edit-slot');

    // ── Pemilih jam operasional (jam : menit terpisah) ──
    // Batas jam hanya dibaca dari wrapper #edit-jam-wrap (data-*), diisi Blade dari config.
    const editJamWrap = document.getElementById('edit-jam-wrap');
    const BATAS_JAM = {
        jamMin: parseInt(editJamWrap?.dataset.jamMin || '8', 10),
        jamMax: parseInt(editJamWrap?.dataset.jamMax || '17', 10),
        menitBuka: parseInt(editJamWrap?.dataset.menitBuka || '0', 10),
        menitTutup: parseInt(editJamWrap?.dataset.menitTutup || '0', 10),
    };
    const TIMES = {
        mulai: {
            jam: document.getElementById('edit-jam-mulai-jam'),
            menit: document.getElementById('edit-jam-mulai-menit'),
            hidden: document.getElementById('jam_mulai'),
        },
        selesai: {
            jam: document.getElementById('edit-jam-selesai-jam'),
            menit: document.getElementById('edit-jam-selesai-menit'),
            hidden: document.getElementById('jam_selesai'),
        },
    };
    const elDurasiSlot = document.getElementById('edit-durasi-slot');
    const elJamPeringatan = document.getElementById('edit-jam-peringatan');

    /**
     * Ubah "HH:MM" menjadi jumlah menit sejak tengah malam.
     * Dipakai untuk membandingkan jam tanpa membandingkan string.
     */
    function jamKeMenit(jam) {
        const [h, m] = String(jam || '').split(':').map(Number);

        return Number.isFinite(h) && Number.isFinite(m) ? h * 60 + m : null;
    }

    /**
     * Susun "HH:MM" dari pasangan jam & menit; null bila belum lengkap agar
     * hidden input tidak terisi setengah dan lolos validasi H:i server.
     */
    function gabungHhmm(tampu) {
        const h = tampu.jam?.value;
        const m = tampu.menit?.value;

        if (h === undefined || h === '' || m === undefined || m === '') {
            return null;
        }

        return `${String(parseInt(h, 10)).padStart(2, '0')}:${String(parseInt(m, 10)).padStart(2, '0')}`;
    }

    /** Terapkan batas jam-menit dan pangkas angka; `max` input tetap bisa dilewati ketikan. */
    function pasangBatasJamField(tampu) {
        const { jam, menit } = tampu;
        if (!jam || !menit) return;

        const clampJam = () => {
            const nilai = parseInt(jam.value, 10);
            if (Number.isNaN(nilai)) return;

            const dibatasi = Math.min(BATAS_JAM.jamMax, Math.max(BATAS_JAM.jamMin, nilai));
            if (dibatasi !== nilai) jam.value = String(dibatasi);
        };

        const clampMenit = () => {
            const nilai = parseInt(menit.value, 10);
            if (Number.isNaN(nilai)) return;

            // Batas menit tergantung jam yang sedang dipilih:
            // jam tutup → maksimal menit jam tutup; jam buka → minimal menit jam buka.
            const jamAngka = parseInt(tampu.jam.value, 10);
            const max = jamAngka === BATAS_JAM.jamMax ? BATAS_JAM.menitTutup : 59;
            const min = jamAngka === BATAS_JAM.jamMin ? BATAS_JAM.menitBuka : 0;

            if (nilai > max) menit.value = String(max);
            if (nilai < min) menit.value = String(min);
        };

        jam.addEventListener('input', () => {
            clampJam();

            // Jam berubah → batas menit ikut berubah; nilai terisi dicek ulang
            // agar tidak meloloskan 17:45 setelah admin menggeser jam ke 17.
            if (menit.value !== '') clampMenit();
        });
        menit.addEventListener('input', () => {
            clampJam();
            clampMenit();
        });
        jam.addEventListener('blur', clampJam);
        menit.addEventListener('blur', clampMenit);
    }

    Object.values(TIMES).forEach(pasangBatasJamField);

    /**
     * Salin gabungan JJ:MM ke hidden input; kosongkan bila belum lengkap agar
     * tidak mengirim nilai basi dari bukaan modal sebelumnya.
     */
    function segarkanHiddenJam() {
        Object.values(TIMES).forEach((tampu) => {
            if (!tampu.hidden) return;
            tampu.hidden.value = gabungHhmm(tampu) ?? '';
        });
    }

    Object.values(TIMES).forEach((tampu) => {
        tampu.jam?.addEventListener('input', perbaruiDurasiSlot);
        tampu.menit?.addEventListener('input', perbaruiDurasiSlot);
    });

    /**
     * Perbarui durasi & peringatan dari hidden input (bukan field angka), agar
     * berlaku juga saat modal dibuka; sinkronisasi angka→hidden selalu di sini.
     */
    function perbaruiDurasiSlot() {
        if (!elDurasiSlot) return;

        segarkanHiddenJam();

        const menitMulai = jamKeMenit(TIMES.mulai.hidden?.value);
        const menitSelesai = jamKeMenit(TIMES.selesai.hidden?.value);

        if (menitMulai === null || menitSelesai === null) {
            elDurasiSlot.textContent = '—';
            return;
        }

        const selisih = menitSelesai - menitMulai;
        const tidakValid = selisih <= 0;

        if (elJamPeringatan) elJamPeringatan.hidden = !tidakValid;

        const jam = Math.floor(selisih / 60);
        const sisaMenit = selisih % 60;

        elDurasiSlot.textContent = tidakValid
            ? 'Tidak valid'
            : (selisih >= 60
                ? `${jam} jam${sisaMenit ? ` ${sisaMenit} menit` : ''}`
                : `${selisih} menit`);

        elDurasiSlot.classList.toggle('text-rose-700', tidakValid);
        elDurasiSlot.classList.toggle('bg-rose-50', tidakValid);
    }

    /**
     * Dropdown dengan kotak cari untuk data yang bisa banyak (pelanggan, sparepart).
     * Markup: tombol `${id}-tombol`, label `${id}-label`, panel `${id}-panel`, input `${id}-cari`, daftar `${id}-daftar`.
     */
    function pasangPilihCari({ id, inputNilai, data, teksCari, judul, info, labelTerpilih, teksKosong }) {
        const akar = document.getElementById(id);
        if (!akar || !inputNilai) return;

        const tombol = document.getElementById(`${id}-tombol`);
        const label = document.getElementById(`${id}-label`);
        const panel = document.getElementById(`${id}-panel`);
        const cari = document.getElementById(`${id}-cari`);
        const daftar = document.getElementById(`${id}-daftar`);
        const labelAwal = label.textContent;
        let hasil = [];
        let sorot = -1;

        const tandaiSorot = () => {
            [...daftar.children].forEach((li, i) => {
                const aktif = i === sorot;
                li.classList.toggle('bg-slate-100', aktif);
                li.setAttribute('aria-selected', String(aktif));
                if (aktif) li.scrollIntoView({ block: 'nearest' });
            });
        };

        const render = () => {
            const kata = cari.value.trim().toLowerCase();
            hasil = data.filter(item => !kata || teksCari(item).toLowerCase().includes(kata));
            sorot = hasil.length ? 0 : -1;
            daftar.replaceChildren();

            if (!hasil.length) {
                const kosong = document.createElement('li');
                kosong.className = 'px-4 py-3 text-sm text-slate-400';
                kosong.textContent = teksKosong;
                daftar.appendChild(kosong);
                return;
            }

            hasil.forEach((item, i) => {
                const li = document.createElement('li');
                li.setAttribute('role', 'option');
                li.className = 'px-4 py-2.5 cursor-pointer hover:bg-slate-100';
                const atas = document.createElement('span');
                atas.className = 'block text-sm font-semibold text-slate-800';
                atas.textContent = judul(item);
                const bawah = document.createElement('span');
                bawah.className = 'block text-xs text-slate-500';
                bawah.textContent = info(item);
                li.append(atas, bawah);
                li.addEventListener('mousedown', e => e.preventDefault());
                li.addEventListener('click', () => pilih(i));
                daftar.appendChild(li);
            });
            tandaiSorot();
        };

        const buka = () => {
            panel.classList.remove('hidden');
            tombol.setAttribute('aria-expanded', 'true');
            cari.value = '';
            render();
            cari.focus();
        };

        const tutup = () => {
            panel.classList.add('hidden');
            tombol.setAttribute('aria-expanded', 'false');
        };

        const pilih = (i) => {
            const item = hasil[i];
            if (!item) return;

            inputNilai.value = item.id;
            label.textContent = labelTerpilih(item);
            label.classList.remove('text-slate-400');
            inputNilai.dispatchEvent(new Event('change'));
            tutup();
            tombol.focus();
        };

        tombol.addEventListener('click', () => (panel.classList.contains('hidden') ? buka() : tutup()));
        cari.addEventListener('input', render);
        cari.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!hasil.length) return;
                sorot = (sorot + (e.key === 'ArrowDown' ? 1 : -1) + hasil.length) % hasil.length;
                tandaiSorot();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                pilih(sorot);
            } else if (e.key === 'Escape') {
                tutup();
                tombol.focus();
            }
        });
        document.addEventListener('click', (e) => {
            if (!akar.contains(e.target)) tutup();
        });

        return {
            kosongkan() {
                inputNilai.value = '';
                label.textContent = labelAwal;
                label.classList.add('text-slate-400');
            },
        };
    }

    // Kirim form apa pun dan tampilkan hasilnya lewat PMMAlert.
    async function kirimForm(form, pesanSukses, judulSukses, onSukses) {
        // fetch() tidak memicu validasi browser, jadi jalankan reportValidity()
        // manual agar required/min/max tidak lolos ke server dan berujung galat SQL.
        if (! form.reportValidity()) {
            return false;
        }

        const formData = new FormData(form);

        // Metode PUT/PATCH dikirim sebagai POST + _method (spoofing Laravel).
        const metodeAsli = (form.dataset.method || 'post').toLowerCase();
        const tujuan = form.dataset.url || form.action;

        if (metodeAsli !== 'post') {
            formData.append('_method', metodeAsli.toUpperCase());
        }

        try {
            const respons = await fetch(tujuan, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            });

            const data = await respons.json().catch(() => ({}));

            if (!respons.ok) {
                // Laravel mengirim {message, errors:{field:[...]}} saat validasi gagal.
                const errorPertama = data.errors
                    ? Object.values(data.errors).flat()[0]
                    : null;
                notify.error(errorPertama || data.message || 'Data gagal disimpan.', {
                    title: 'Gagal Menyimpan',
                });

                return false;
            }

            notify.success(data.message || pesanSukses, { title: judulSukses });
            if (onSukses) onSukses(data);

            return true;
        } catch (err) {
            console.error('Error mengirim form:', err);
            notify.error('Gagal terhubung ke server. Silakan coba lagi.', {
                title: 'Koneksi Bermasalah',
            });

            return false;
        }
    }

    function openModalEditSlot(data) {
        if (!modalEditSlot) return;

        const { jamMulai, jamSelesai, tanggal, kuota, terisi, status, url } = data;

        const infoJamEl = document.getElementById('modal-edit-info-jam');
        const infoTanggalEl = document.getElementById('modal-edit-info-tanggal');
        const inputKuota = document.getElementById('edit-kuota');
        const infoTerisi = document.getElementById('edit-terisi-info');
        const selectStatus = document.getElementById('edit-status');

        // Pecah "HH:MM" dari dataset ke pasangan JJ : MM. Hidden input
        // diisi ulang lewat `segarkanHiddenJam` di perbaruiDurasiSlot.
        const pecahHhmm = (jam) => String(jam || '').split(':');
        const [mulaiJam, mulaiMenit] = pecahHhmm(jamMulai);
        const [selesaiJam, selesaiMenit] = pecahHhmm(jamSelesai);

        if (TIMES.mulai.jam) TIMES.mulai.jam.value = mulaiJam || '';
        if (TIMES.mulai.menit) TIMES.mulai.menit.value = mulaiMenit || '';
        if (TIMES.selesai.jam) TIMES.selesai.jam.value = selesaiJam || '';
        if (TIMES.selesai.menit) TIMES.selesai.menit.value = selesaiMenit || '';

        perbaruiDurasiSlot();

        if (infoJamEl) infoJamEl.textContent = (jamMulai && jamSelesai) ? `${jamMulai} - ${jamSelesai}` : '—';
        if (infoTanggalEl) infoTanggalEl.textContent = tanggal || '-';
        if (inputKuota) inputKuota.value = kuota || 1;
        if (infoTerisi) infoTerisi.textContent = `${terisi || 0} Mobil`;
        if (selectStatus && status) selectStatus.value = status;

        // URL aksi berasal dari route() di sisi server, bukan disusun di JS.
        if (formEditSlot && url) {
            formEditSlot.dataset.url = url;
            formEditSlot.dataset.method = 'put';
        }

        modalEditSlot.classList.remove('hidden');
        setTimeout(() => {
            modalEditSlot.classList.remove('opacity-0');
            modalEditSlot.classList.add('opacity-100');
            if (modalEditCard) {
                modalEditCard.classList.remove('scale-95');
                modalEditCard.classList.add('scale-100');
            }
        }, 10);
    }

    function closeModalEditSlot() {
        if (!modalEditSlot) return;
        modalEditSlot.classList.remove('opacity-100');
        modalEditSlot.classList.add('opacity-0');
        if (modalEditCard) {
            modalEditCard.classList.remove('scale-100');
            modalEditCard.classList.add('scale-95');
        }
        setTimeout(() => {
            modalEditSlot.classList.add('hidden');
        }, 200);
    }

    document.querySelectorAll('.btn-edit-slot').forEach(btn => {
        btn.addEventListener('click', function () {
            // data-jam-mulai / data-jam-selesai di HTML dibaca sebagai
            // dataset.jamMulai / dataset.jamSelesai (tanda hubung → huruf besar).
            const data = {
                jamMulai: this.dataset.jamMulai,
                jamSelesai: this.dataset.jamSelesai,
                tanggal: this.dataset.tanggal || '-',
                kuota: this.dataset.kuota || '1',
                terisi: this.dataset.terisi || '0',
                status: this.dataset.status || 'dibuka',
                url: this.dataset.url
            };
            openModalEditSlot(data);
        });
    });

    btnsCloseEditSlot.forEach(btn => btn.addEventListener('click', closeModalEditSlot));

    if (modalEditSlot) {
        modalEditSlot.addEventListener('click', (e) => {
            if (e.target === modalEditSlot) closeModalEditSlot();
        });
    }

    if (formEditSlot) {
        formEditSlot.addEventListener('submit', async function (e) {
            e.preventDefault();

            const berhasil = await kirimForm(
                formEditSlot,
                'Perubahan kuota & status slot berhasil disimpan.',
                'Perubahan Tersimpan',
                () => {
                    closeModalEditSlot();
                    reloadAfter();
                }
            );

            if (!berhasil) {
                return;
            }
        });
    }

    // ESC menutup modal yang aktif.
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (modalPesanan && !modalPesanan.classList.contains('hidden')) closeModalPesanan();
            if (modalEditSlot && !modalEditSlot.classList.contains('hidden')) closeModalEditSlot();
        }
    });

    // --- Mekanik pembantu: maksimal sesuai data-maks, dan tidak boleh sama dengan penanggung jawab ---
    const grupPembantu = document.getElementById('pembantu-mekanik-modal');
    const pilihPenanggungJawab = document.getElementById('select-mekanik-modal');

    function aturPilihanPembantu() {
        if (!grupPembantu) return;

        const maks = Number(grupPembantu.dataset.maks || 2);
        const kotak = grupPembantu.querySelectorAll('.cek-pembantu');
        const idPenanggungJawab = pilihPenanggungJawab?.value || '';

        kotak.forEach(cek => {
            if (cek.value === idPenanggungJawab) cek.checked = false;
        });

        const jumlahDipilih = grupPembantu.querySelectorAll('.cek-pembantu:checked').length;

        kotak.forEach(cek => {
            cek.disabled = idSibuk.has(Number(cek.value))
                || cek.value === idPenanggungJawab
                || (!cek.checked && jumlahDipilih >= maks);
        });
    }

    grupPembantu?.addEventListener('change', aturPilihanPembantu);
    pilihPenanggungJawab?.addEventListener('change', aturPilihanPembantu);
    aturPilihanPembantu();

    // 3. SUBMIT HANDLER FORM TERIMA & TOLAK PESANAN
    [formTerima, formTolak].forEach(form => {
        if (!form) return;

        form.addEventListener('submit', function (e) {
            e.preventDefault();

            const isTerima = form.id === 'form-terima-modal';
            const formData = new FormData(form);

            if (isTerima) {
                const idMekanik = formData.get('id_mekanik');
                if (!idMekanik) {
                    notify.warning('Harap pilih mekanik penanggung jawab terlebih dahulu.', {
                        title: 'Mekanik Belum Dipilih',
                    });
                    return;
                }
            } else {
                const keterangan = formData.get('keterangan');
                if (!keterangan || !keterangan.toString().trim()) {
                    notify.warning('Harap isi alasan penolakan pesanan.', {
                        title: 'Alasan Penolakan Kosong',
                    });
                    return;
                }
            }

            const actionUrl = form.action;

            fetch(actionUrl, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            })
            .then(async res => {
                const raw = await res.text();
                let data = {};

                try {
                    data = raw ? JSON.parse(raw) : {};
                } catch {
                    data = raw ? { message: raw } : {};
                }

                if (!res.ok) {
                    const validation = data.errors
                        ? Object.values(data.errors).flat().join(' ')
                        : '';
                    notify.error(validation || data.message || 'Permintaan gagal diproses.', {
                        title: 'Gagal',
                    });

                    return;
                }

                const judul = isTerima ? 'Pesanan Diterima' : 'Pesanan Ditolak';
                const pesan = isTerima
                    ? 'Pesanan berhasil diterima dan mekanik telah ditugaskan.'
                    : 'Pesanan telah ditolak dengan catatan penolakan.';

                notify[isTerima ? 'success' : 'info'](data.message || pesan, { title: judul });
                closeModalPesanan();
                reloadAfter();
            })
            .catch(err => {
                console.error('Error submitting form:', err);
                notify.error('Gagal terhubung ke server. Silakan coba lagi.', {
                    title: 'Koneksi Bermasalah',
                });
            });
        });
    });

    // 6. AKSI ALUR PESANAN (Kerjakan → Selesaikan)
    /**
     * Kirim aksi ke server setelah dikonfirmasi pengguna; dipakai bersama tombol
     * Kerjakan, Selesaikan, dan aksi pesanan lain agar alurnya konsisten.
     */
    async function kirimAksiPesanan(btn, opsi) {
        const tujuan = btn.dataset.url;
        const kode = btn.dataset.kode || 'pesanan ini';

        if (!tujuan) {
            notify.error('Tautan aksi tidak ditemukan. Muat ulang halaman.', { title: 'Gagal' });

            return;
        }

        const disetujui = await notify.confirm(opsi.pesan(kode), {
            title: opsi.judulKonfirmasi,
            confirmText: opsi.teksKonfirmasi,
            cancelText: 'Batal',
        });

        if (!disetujui) {
            return;
        }

        try {
            const respons = await fetch(tujuan, {
                method: opsi.metode || 'PATCH',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            });

            const data = await respons.json().catch(() => ({}));

            if (!respons.ok) {
                notify.error(data.message || opsi.pesanGagal, { title: 'Gagal' });

                return;
            }

            notify.success(data.message || opsi.pesanSukses, { title: opsi.judulSukses });

            if (data.redirect) {
                window.setTimeout(() => { window.location.href = data.redirect; }, 1100);
            } else {
                reloadAfter();
            }
        } catch (err) {
            console.error(opsi.logGalat, err);
            notify.error('Gagal terhubung ke server. Silakan coba lagi.', {
                title: 'Koneksi Bermasalah',
            });
        }
    }

    // Hapus pesanan web yang belum diproses; server mengarahkan ke daftar.
    document.querySelectorAll('.btn-hapus-pesanan').forEach(btn => {
        btn.addEventListener('click', function () {
            kirimAksiPesanan(this, {
                metode: 'DELETE',
                pesan: (kode) => `Hapus ${kode}? Pesanan dan rinciannya dihapus permanen, kuota slot dikembalikan. Tindakan ini tidak dapat dibatalkan.`,
                judulKonfirmasi: 'Hapus Pesanan?',
                teksKonfirmasi: 'Ya, Hapus',
                pesanSukses: 'Pesanan berhasil dihapus.',
                judulSukses: 'Pesanan Dihapus',
                pesanGagal: 'Pesanan gagal dihapus.',
                logGalat: 'Error menghapus pesanan:',
            });
        });
    });

    // --- Tambah dan lepas mekanik pembantu di detail pesanan ---
    const formTambahPembantu = document.getElementById('form-tambah-pembantu');
    formTambahPembantu?.addEventListener('submit', async (e) => {
        e.preventDefault();
        await kirimForm(formTambahPembantu, 'Mekanik pembantu ditambahkan.', 'Tim Diperbarui', reloadAfter);
    });

    document.querySelectorAll('.btn-cek-oke').forEach(btn => {
        btn.addEventListener('click', function () {
            kirimAksiPesanan(this, {
                metode: 'POST',
                pesan: (kode) => `Mobil untuk ${kode} sudah oke?`,
                judulKonfirmasi: 'Mobil Sudah Oke?',
                teksKonfirmasi: 'Ya, Sudah Oke',
                pesanSukses: 'Mobil dinyatakan oke.',
                judulSukses: 'Pemeriksaan Selesai',
                pesanGagal: 'Pemeriksaan gagal dicatat.',
                logGalat: 'Pemeriksaan gagal:',
            });
        });
    });

    const formGantiPj = document.getElementById('form-ganti-penanggung-jawab');
    formGantiPj?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!formGantiPj.reportValidity()) return;

        const pilihan = formGantiPj.querySelector('select');
        const nama = pilihan.options[pilihan.selectedIndex]?.text.trim() || 'mekanik ini';
        const yakin = await notify.confirm(
            `${nama} akan menjadi penanggung jawab. Penanggung jawab lama dilepas; bila sudah mulai bekerja, riwayat kerjanya tetap tersimpan.`,
            { title: 'Ganti Penanggung Jawab?', confirmText: 'Ya, Ganti', cancelText: 'Batal' }
        );
        if (!yakin) return;

        await kirimForm(formGantiPj, 'Penanggung jawab diganti.', 'Tim Diperbarui', reloadAfter);
    });

    // Jawaban persetujuan yang disampaikan pelanggan lewat telepon, dicatat admin.
    document.querySelectorAll('.form-jawaban-persetujuan').forEach(form => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            await kirimForm(form, 'Jawaban pelanggan dicatat.', 'Persetujuan Dicatat', reloadAfter);
        });
    });

    document.querySelectorAll('.btn-lepas-mekanik').forEach(btn => {
        btn.addEventListener('click', function () {
            const nama = this.dataset.nama || 'mekanik ini';
            kirimAksiPesanan(this, {
                metode: 'DELETE',
                pesan: () => `${nama} akan dilepas dari tim pesanan ini. Riwayat kerjanya tetap tersimpan.`,
                judulKonfirmasi: 'Lepas Mekanik?',
                teksKonfirmasi: 'Ya, Lepas',
                pesanGagal: 'Mekanik gagal dilepas.',
                pesanSukses: `${nama} dilepas dari tim.`,
                judulSukses: 'Tim Diperbarui',
                logGalat: 'Error melepas mekanik:',
            });
        });
    });

    // Mulai kerjakan: mekanik mulai mengerjakan kendaraan.
    document.querySelectorAll('.btn-kerjakan-pesanan').forEach(btn => {
        btn.addEventListener('click', function () {
            kirimAksiPesanan(this, {
                pesan: (kode) => `Tandai ${kode} mulai dikerjakan? Status berubah menjadi "Dikerjakan" dan pelanggan menerima notifikasi.`,
                judulKonfirmasi: 'Mulai Kerjakan Pesanan?',
                teksKonfirmasi: 'Ya, Mulai Kerjakan',
                pesanSukses: 'Pesanan ditandai sedang dikerjakan.',
                judulSukses: 'Pengerjaan Dimulai',
                pesanGagal: 'Pesanan gagal ditandai dikerjakan.',
                logGalat: 'Error memulai pengerjaan:',
            });
        });
    });

    document.querySelectorAll('.btn-mobil-datang').forEach(btn => {
        btn.addEventListener('click', function () {
            kirimAksiPesanan(this, {
                pesan: (kode) => `Catat mobil untuk ${kode} sudah datang?`,
                judulKonfirmasi: 'Mobil Datang?',
                teksKonfirmasi: 'Ya, Catat',
                pesanSukses: 'Kedatangan mobil dicatat.',
                judulSukses: 'Mobil Datang',
                pesanGagal: 'Kedatangan gagal dicatat.',
                logGalat: 'Gagal mencatat kedatangan:',
            });
        });
    });

    document.querySelectorAll('.btn-maafkan, .btn-buka-blokir').forEach(btn => {
        btn.addEventListener('click', function () {
            const buka = this.classList.contains('btn-buka-blokir');
            kirimAksiPesanan(this, {
                pesan: (kode) => buka ? `Buka blokir ${kode}?` : `Maafkan ketidakhadiran ${kode}?`,
                judulKonfirmasi: buka ? 'Buka Blokir?' : 'Maafkan?',
                teksKonfirmasi: 'Ya, Lanjutkan',
                pesanSukses: buka ? 'Blokir dibuka.' : 'Ketidakhadiran dimaafkan.',
                judulSukses: 'Berhasil',
                pesanGagal: 'Tindakan gagal.',
                logGalat: 'Tindakan gagal:',
            });
        });
    });

    // Pelanggan tidak datang setelah toleransi: pesanan dibatalkan, kuota kembali.
    document.querySelectorAll('.btn-tidak-datang').forEach(btn => {
        btn.addEventListener('click', function () {
            kirimAksiPesanan(this, {
                pesan: (kode) => `Tandai pelanggan ${kode} tidak datang? Pesanan dibatalkan, kuota slot dikembalikan, mekanik dibebaskan, dan pelanggan diminta membuat pesanan baru.`,
                judulKonfirmasi: 'Pelanggan Tidak Datang?',
                teksKonfirmasi: 'Ya, Batalkan Pesanan',
                pesanSukses: 'Pesanan dibatalkan karena pelanggan tidak datang.',
                judulSukses: 'Pesanan Dibatalkan',
                pesanGagal: 'Pesanan gagal ditandai tidak datang.',
                logGalat: 'Error menandai tidak datang:',
            });
        });
    });

    // Pelanggan datang terlambat: slot dilepas, dilayani sebagai antrean langsung.
    document.querySelectorAll('.btn-jadikan-walk-in').forEach(btn => {
        btn.addEventListener('click', function () {
            kirimAksiPesanan(this, {
                pesan: (kode) => `Pelanggan ${kode} datang terlambat? Slot jadwalnya dilepas dan pesanan dilayani sebagai walk-in dengan tim mekanik yang sama.`,
                judulKonfirmasi: 'Jadikan Walk-in?',
                teksKonfirmasi: 'Ya, Jadikan Walk-in',
                pesanSukses: 'Pesanan dilayani sebagai walk-in.',
                judulSukses: 'Dilayani sebagai Walk-in',
                pesanGagal: 'Pesanan gagal dijadikan walk-in.',
                logGalat: 'Error menjadikan walk-in:',
            });
        });
    });

    // --- Modal tes akhir sebelum Siap Dicek: form wajib, bukan PATCH tanpa body ---
    const modalSiapDicek = document.getElementById('modal-siap-dicek');
    const modalSiapDicekCard = document.getElementById('modal-siap-dicek-card');
    const formSiapDicek = document.getElementById('form-siap-dicek');

    document.querySelectorAll('.btn-open-modal-siap-dicek').forEach(btn => {
        btn.addEventListener('click', () => {
            formSiapDicek?.reset();
            bukaModal(modalSiapDicek, modalSiapDicekCard);
        });
    });

    document.querySelectorAll('.btn-close-siap-dicek, .btn-cancel-siap-dicek').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalSiapDicek, modalSiapDicekCard));
    });

    if (modalSiapDicek) {
        modalSiapDicek.addEventListener('click', (e) => {
            if (e.target === modalSiapDicek) tutupModal(modalSiapDicek, modalSiapDicekCard);
        });
    }

    if (formSiapDicek) {
        formSiapDicek.addEventListener('submit', async (e) => {
            e.preventDefault();

            const berhasil = await kirimForm(formSiapDicek, 'Pesanan siap dicek.', 'Siap Dicek', () => {
                tutupModal(modalSiapDicek, modalSiapDicekCard);
                reloadAfter();
            });

            if (berhasil) formSiapDicek.reset();
        });
    }

    // --- Modal berhenti dan ambil mobil setelah servis ulang ---
    const modalBerhenti = document.getElementById('modal-berhenti');
    const modalBerhentiCard = document.getElementById('modal-berhenti-card');
    const formBerhenti = document.getElementById('form-berhenti');

    document.querySelectorAll('.btn-open-modal-berhenti').forEach(btn => {
        btn.addEventListener('click', () => {
            formBerhenti?.reset();
            bukaModal(modalBerhenti, modalBerhentiCard);
        });
    });

    document.querySelectorAll('.btn-close-berhenti, .btn-cancel-berhenti').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalBerhenti, modalBerhentiCard));
    });

    if (modalBerhenti) {
        modalBerhenti.addEventListener('click', (e) => {
            if (e.target === modalBerhenti) tutupModal(modalBerhenti, modalBerhentiCard);
        });
    }

    if (formBerhenti) {
        formBerhenti.addEventListener('submit', async (e) => {
            e.preventDefault();

            const berhasil = await kirimForm(formBerhenti, 'Pesanan selesai dengan catatan.', 'Pesanan Ditutup', () => {
                tutupModal(modalBerhenti, modalBerhentiCard);
                reloadAfter();
            });

            if (berhasil) formBerhenti.reset();
        });
    }

    // --- Modal pelanggan masih bermasalah setelah Siap Dicek ---
    const modalCekBermasalah = document.getElementById('modal-cek-bermasalah');
    const modalCekBermasalahCard = document.getElementById('modal-cek-bermasalah-card');
    const formCekBermasalah = document.getElementById('form-cek-bermasalah');

    document.querySelectorAll('.btn-open-modal-cek-bermasalah').forEach(btn => {
        btn.addEventListener('click', () => {
            formCekBermasalah?.reset();
            bukaModal(modalCekBermasalah, modalCekBermasalahCard);
        });
    });

    document.querySelectorAll('.btn-cancel-cek-bermasalah').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalCekBermasalah, modalCekBermasalahCard));
    });

    if (modalCekBermasalah) {
        modalCekBermasalah.addEventListener('click', (e) => {
            if (e.target === modalCekBermasalah) tutupModal(modalCekBermasalah, modalCekBermasalahCard);
        });
    }

    if (formCekBermasalah) {
        formCekBermasalah.addEventListener('submit', async (e) => {
            e.preventDefault();

            const berhasil = await kirimForm(formCekBermasalah, 'Pesanan kembali dikerjakan.', 'Masih Bermasalah', () => {
                tutupModal(modalCekBermasalah, modalCekBermasalahCard);
                reloadAfter();
            });

            if (berhasil) formCekBermasalah.reset();
        });
    }

    // --- Modal Bukan Garansi: jasa kembali ditagih normal ---
    const modalBukanGaransi = document.getElementById('modal-bukan-garansi');
    const modalBukanGaransiCard = document.getElementById('modal-bukan-garansi-card');
    const formBukanGaransi = document.getElementById('form-bukan-garansi');

    document.querySelectorAll('.btn-open-modal-bukan-garansi').forEach(btn => {
        btn.addEventListener('click', () => {
            formBukanGaransi?.reset();
            bukaModal(modalBukanGaransi, modalBukanGaransiCard);
        });
    });

    document.querySelectorAll('.btn-cancel-bukan-garansi').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalBukanGaransi, modalBukanGaransiCard));
    });

    if (modalBukanGaransi) {
        modalBukanGaransi.addEventListener('click', (e) => {
            if (e.target === modalBukanGaransi) tutupModal(modalBukanGaransi, modalBukanGaransiCard);
        });
    }

    if (formBukanGaransi) {
        formBukanGaransi.addEventListener('submit', async (e) => {
            e.preventDefault();

            const berhasil = await kirimForm(formBukanGaransi, 'Pesanan ditandai bukan garansi.', 'Bukan Garansi', () => {
                tutupModal(modalBukanGaransi, modalBukanGaransiCard);
                reloadAfter();
            });

            if (berhasil) formBukanGaransi.reset();
        });
    }

    // --- Modal tandai item ditanggung bengkel (jasa / sparepart) ---
    const modalTandaiDitanggung = document.getElementById('modal-tandai-ditanggung');
    const modalTandaiDitanggungCard = document.getElementById('modal-tandai-ditanggung-card');
    const formTandaiDitanggung = document.getElementById('form-tandai-ditanggung');
    const inputTandaiNilai = document.getElementById('tandai-ditanggung-nilai');
    const inputTandaiAlasan = document.getElementById('tandai-ditanggung-alasan');
    const infoTandaiNama = document.getElementById('tandai-ditanggung-nama');
    const judulTandai = document.getElementById('modal-tandai-ditanggung-title');

    document.querySelectorAll('.btn-tandai-ditanggung').forEach(btn => {
        btn.addEventListener('click', () => {
            const ditanggung = btn.dataset.ditanggung === '1';

            formTandaiDitanggung?.reset();
            if (formTandaiDitanggung) {
                formTandaiDitanggung.dataset.url = btn.dataset.url || '';
                formTandaiDitanggung.dataset.method = 'patch';
            }

            if (inputTandaiNilai) inputTandaiNilai.value = ditanggung ? '1' : '0';
            if (inputTandaiAlasan) inputTandaiAlasan.required = ditanggung;
            if (infoTandaiNama) {
                infoTandaiNama.textContent = [btn.dataset.jenis, btn.dataset.nama].filter(Boolean).join(' ');
            }
            if (judulTandai) judulTandai.textContent = ditanggung ? 'Tanggung Bengkel' : 'Batalkan Tanggungan';

            bukaModal(modalTandaiDitanggung, modalTandaiDitanggungCard);
        });
    });

    document.querySelectorAll('.btn-close-tandai-ditanggung, .btn-cancel-tandai-ditanggung').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalTandaiDitanggung, modalTandaiDitanggungCard));
    });

    if (modalTandaiDitanggung) {
        modalTandaiDitanggung.addEventListener('click', (e) => {
            if (e.target === modalTandaiDitanggung) tutupModal(modalTandaiDitanggung, modalTandaiDitanggungCard);
        });
    }

    if (formTandaiDitanggung) {
        formTandaiDitanggung.addEventListener('submit', async (e) => {
            e.preventDefault();

            if (!formTandaiDitanggung.dataset.url) {
                notify.error('Tautan aksi tidak ditemukan. Muat ulang halaman.', { title: 'Gagal' });

                return;
            }

            const berhasil = await kirimForm(formTandaiDitanggung, 'Tagihan diperbarui.', 'Tagihan Diperbarui', () => {
                tutupModal(modalTandaiDitanggung, modalTandaiDitanggungCard);
                reloadAfter();
            });

            if (berhasil) formTandaiDitanggung.reset();
        });
    }

    // --- Pengingat tinjau tagihan sebelum mencatat pembayaran ---
    const cekTinjauTagihan = document.getElementById('bayar-tinjau-tagihan');
    const btnBayarSubmit = document.getElementById('btn-bayar-submit');

    if (cekTinjauTagihan && btnBayarSubmit) {
        const perbaruiTombolBayar = () => {
            btnBayarSubmit.disabled = !cekTinjauTagihan.checked;
        };

        cekTinjauTagihan.addEventListener('change', perbaruiTombolBayar);
        perbaruiTombolBayar();
    }

    // --- Sparepart ditanggung bengkel saat servis ulang ---
    const cekDitanggungBengkel = document.getElementById('catat-ditanggung-bengkel');
    const wadahAlasanDitanggung = document.getElementById('catat-alasan-ditanggung-wadah');
    const inputAlasanDitanggung = document.getElementById('catat-alasan-ditanggung');

    if (cekDitanggungBengkel && wadahAlasanDitanggung && inputAlasanDitanggung) {
        const perbaruiAlasanDitanggung = () => {
            wadahAlasanDitanggung.classList.toggle('hidden', !cekDitanggungBengkel.checked);
            inputAlasanDitanggung.required = cekDitanggungBengkel.checked;
        };

        cekDitanggungBengkel.addEventListener('change', perbaruiAlasanDitanggung);
        perbaruiAlasanDitanggung();
    }

    // 7. MODAL JADWALKAN ULANG DEADLINE
    const modalReschedule = document.getElementById('modal-reschedule');
    const modalRescheduleCard = document.getElementById('modal-reschedule-card');
    const formReschedule = document.getElementById('form-reschedule');
    const btnBukaReschedule = document.querySelectorAll('.btn-open-modal-reschedule');
    const btnTutupReschedule = document.getElementById('btn-close-reschedule');
    const btnBatalReschedule = document.querySelectorAll('.btn-cancel-reschedule');

    /**
     * Buka modal reschedule dengan data deadline saat ini dari data-* tombol.
     * Dataset kebab-case → camelCase: data-target-sekarang → targetSekarang.
     */
    function bukaModalReschedule(btn) {
        if (!modalReschedule) return;

        // `data-target-iso` adalah jam dinding WIB; diurai netral zona waktu
        // agar zona waktu browser tidak menggeser isi form.
        const targetMs = btn.dataset.targetIso
            ? Date.parse(`${btn.dataset.targetIso}:00Z`)
            : Date.now();
        const dasar = new Date(targetMs + 30 * 60 * 1000);
        const pad = (n) => String(n).padStart(2, '0');
        const isoLokal = `${dasar.getUTCFullYear()}-${pad(dasar.getUTCMonth() + 1)}-${pad(dasar.getUTCDate())}`
            + `T${pad(dasar.getUTCHours())}:${pad(dasar.getUTCMinutes())}`;

        document.getElementById('reschedule-target').value = isoLokal;
        document.getElementById('reschedule-ambang').value = btn.dataset.ambang || 30;
        document.getElementById('reschedule-versi').value = btn.dataset.versi || '';

        bukaModal(modalReschedule, modalRescheduleCard);
    }

    btnBukaReschedule.forEach(btn => {
        btn.addEventListener('click', () => bukaModalReschedule(btn));
    });

    if (btnTutupReschedule) btnTutupReschedule.addEventListener('click', () => tutupModal(modalReschedule, modalRescheduleCard));
    btnBatalReschedule.forEach(btn => btn.addEventListener('click', () => tutupModal(modalReschedule, modalRescheduleCard)));

    if (modalReschedule) {
        modalReschedule.addEventListener('click', (e) => {
            if (e.target === modalReschedule) tutupModal(modalReschedule, modalRescheduleCard);
        });
    }

    // Submit reschedule: kirim sebagai POST biasa ke endpoint web admin.
    if (formReschedule) {
        formReschedule.addEventListener('submit', async function (e) {
            e.preventDefault();

            const berhasil = await kirimForm(
                formReschedule,
                'Deadline servis berhasil dijadwalkan ulang.',
                'Deadline Diperbarui',
                () => {
                    tutupModal(modalReschedule, modalRescheduleCard);
                    reloadAfter();
                }
            );

            if (berhasil) {
                formReschedule.reset();
            }
        });
    }

    // 5. CRUD MASTER DATA MEKANIK
    const modalTambahMekanik = document.getElementById('modal-tambah-mekanik');
    const modalTambahMekanikCard = document.getElementById('modal-tambah-mekanik-card');
    const formTambahMekanik = document.getElementById('form-tambah-mekanik');

    const modalEditMekanik = document.getElementById('modal-edit-mekanik');
    const modalEditMekanikCard = document.getElementById('modal-edit-mekanik-card');
    const formEditMekanik = document.getElementById('form-edit-mekanik');

    /**
     * Buka/tutup modal dengan animasi halus (pola sama seperti modal slot).
     */
    function bukaModal(modal, kartu) {
        if (!modal) return;
        modal.classList.remove('hidden');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            modal.classList.add('opacity-100');
            if (kartu) {
                kartu.classList.remove('scale-95');
                kartu.classList.add('scale-100');
            }
        }, 10);
    }

    function tutupModal(modal, kartu) {
        if (!modal) return;
        modal.classList.remove('opacity-100');
        modal.classList.add('opacity-0');
        if (kartu) {
            kartu.classList.remove('scale-100');
            kartu.classList.add('scale-95');
        }
        setTimeout(() => modal.classList.add('hidden'), 200);
    }

    // --- Pilih keahlian mekanik: centang + kolom "Keahlian lain"; maksimal 4. ---
    const BATAS_KEAHLIAN = 4;

    function perbaruiBatasKeahlian(wadah) {
        const terpilih = wadah.querySelectorAll('.cek-keahlian:checked').length;
        const lain = wadah.querySelector('[data-input-keahlian-lain]');
        const penuh = terpilih >= BATAS_KEAHLIAN;

        wadah.querySelectorAll('.cek-keahlian:not(:checked)').forEach((kotak) => {
            kotak.disabled = penuh;
        });

        if (lain) lain.disabled = penuh;

        const info = wadah.querySelector('[data-batas-keahlian]');
        if (info) {
            info.textContent = penuh
                ? 'Maksimal 4 keahlian. Lepas salah satu untuk mengganti.'
                : 'Maksimal 4 keahlian. Keahlian yang sudah ada di daftar tidak perlu ditulis ulang.';
        }
    }

    function isiCentangKeahlian(wadah, daftar) {
        if (!wadah) return;

        const nilai = daftar.map((k) => String(k).toLowerCase());

        wadah.querySelectorAll('.cek-keahlian').forEach((kotak) => {
            kotak.checked = nilai.includes(kotak.value.toLowerCase());
        });

        // Keahlian lama yang tidak ada di daftar centang ditulis di kolom "lain".
        const lain = wadah.querySelector('[data-input-keahlian-lain]');
        if (lain) {
            const nilaiCentang = Array.from(wadah.querySelectorAll('.cek-keahlian'))
                .map((kotak) => kotak.value.toLowerCase());
            lain.value = daftar.filter((k) => !nilaiCentang.includes(String(k).toLowerCase())).join(', ');
        }

        perbaruiBatasKeahlian(wadah);
    }

    function siapkanWadahKeahlian(wadah) {
        if (!wadah) return;

        wadah.querySelectorAll('.cek-keahlian').forEach((kotak) => {
            kotak.addEventListener('change', () => perbaruiBatasKeahlian(wadah));
        });

        perbaruiBatasKeahlian(wadah);
    }

    function tambahKeahlianLain(form) {
        form.querySelectorAll('[data-keahlian-tambahan]').forEach((el) => el.remove());

        const lain = form.querySelector('[data-input-keahlian-lain]');
        const nilai = (lain?.value || '')
            .split(',')
            .map((v) => v.trim())
            .filter(Boolean);

        nilai.forEach((v) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'keahlian[]';
            input.value = v;
            input.dataset.keahlianTambahan = '1';
            form.appendChild(input);
        });
    }

    document.querySelectorAll('[data-pilih-keahlian]').forEach(siapkanWadahKeahlian);

    function keahlianTerisi(form) {
        tambahKeahlianLain(form);

        // Kotak yang tidak dicentang juga bernama keahlian[], jadi hanya hitung yang dicentang.
        const jumlah = form.querySelectorAll('.cek-keahlian:checked, [data-keahlian-tambahan]').length;
        if (jumlah === 0) {
            notify.error('Pilih minimal satu keahlian mekanik.', { title: 'Keahlian Belum Dipilih' });
            return false;
        }

        if (jumlah > BATAS_KEAHLIAN) {
            notify.error('Maksimal 4 keahlian per mekanik.', { title: 'Keahlian Terlalu Banyak' });
            return false;
        }

        return true;
    }

    // --- Modal Tambah ---
    document.querySelectorAll('.btn-open-tambah-mekanik, #btn-open-tambah-mekanik').forEach(btn => {
        btn.addEventListener('click', () => {
            if (formTambahMekanik) {
                formTambahMekanik.reset();
                isiCentangKeahlian(formTambahMekanik.querySelector('[data-pilih-keahlian]'), []);
            }
            bukaModal(modalTambahMekanik, modalTambahMekanikCard);
        });
    });

    document.querySelectorAll('.btn-close-tambah-mekanik').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalTambahMekanik, modalTambahMekanikCard));
    });

    if (modalTambahMekanik) {
        modalTambahMekanik.addEventListener('click', (e) => {
            if (e.target === modalTambahMekanik) tutupModal(modalTambahMekanik, modalTambahMekanikCard);
        });
    }

    if (formTambahMekanik) {
        formTambahMekanik.addEventListener('submit', async (e) => {
            e.preventDefault();

            if (!keahlianTerisi(formTambahMekanik)) return;

            const berhasil = await kirimForm(
                formTambahMekanik,
                'Mekanik baru berhasil ditambahkan.',
                'Mekanik Tersimpan',
                () => {
                    tutupModal(modalTambahMekanik, modalTambahMekanikCard);
                    reloadAfter();
                }
            );

            if (berhasil) formTambahMekanik.reset();
        });
    }

    // --- Modal Edit ---
    function bukaModalEditMekanik(data) {
        if (!modalEditMekanik) return;

        const elNama = document.getElementById('edit-nama-mekanik');
        const elNoHp = document.getElementById('edit-no-hp-mekanik');
        const elAktif = document.getElementById('edit-aktif');

        if (elNama) elNama.value = data.nama || '';
        if (elNoHp) elNoHp.value = data.noHp || '';
        if (elAktif) elAktif.checked = data.aktif === '1';

        let keahlian = [];
        try {
            keahlian = JSON.parse(data.keahlian || '[]');
        } catch (err) {
            keahlian = [];
        }
        isiCentangKeahlian(formEditMekanik?.querySelector('[data-pilih-keahlian]'), keahlian);

        // URL aksi dari route() di sisi server, bukan disusun di JS.
        if (formEditMekanik && data.url) {
            formEditMekanik.dataset.url = data.url;
            formEditMekanik.dataset.method = 'put';
        }

        bukaModal(modalEditMekanik, modalEditMekanikCard);
    }

    document.querySelectorAll('.btn-edit-mekanik').forEach(btn => {
        btn.addEventListener('click', function () {
            bukaModalEditMekanik({
                nama: this.dataset.nama,
                keahlian: this.dataset.keahlian,
                noHp: this.dataset.noHp,
                aktif: this.dataset.aktif,
                url: this.dataset.url
            });
        });
    });

    document.querySelectorAll('.btn-close-edit-mekanik').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalEditMekanik, modalEditMekanikCard));
    });

    if (modalEditMekanik) {
        modalEditMekanik.addEventListener('click', (e) => {
            if (e.target === modalEditMekanik) tutupModal(modalEditMekanik, modalEditMekanikCard);
        });
    }

    if (formEditMekanik) {
        formEditMekanik.addEventListener('submit', async (e) => {
            e.preventDefault();

            if (!keahlianTerisi(formEditMekanik)) return;

            await kirimForm(
                formEditMekanik,
                'Data mekanik berhasil diperbarui.',
                'Perubahan Tersimpan',
                () => {
                    tutupModal(modalEditMekanik, modalEditMekanikCard);
                    reloadAfter();
                }
            );
        });
    }

    // --- Aktif / Nonaktifkan ---
    document.querySelectorAll('.btn-toggle-mekanik').forEach(btn => {
        btn.addEventListener('click', async function () {
            const tujuan = this.dataset.url;
            const nama = this.dataset.nama || 'mekanik ini';
            const akanNonaktif = this.dataset.aktif === '1';

            if (!tujuan) {
                notify.error('Tautan aksi tidak ditemukan. Muat ulang halaman.', { title: 'Gagal' });

                return;
            }

            const pesan = akanNonaktif
                ? `${nama} tidak akan muncul pada pilihan penugasan saat menerima pesanan. Riwayat pengerjaannya tetap tersimpan.`
                : `${nama} akan muncul kembali pada pilihan penugasan mekanik.`;

            const disetujui = await notify.confirm(pesan, {
                title: akanNonaktif ? 'Nonaktifkan Mekanik?' : 'Aktifkan Mekanik?',
                confirmText: akanNonaktif ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan',
                cancelText: 'Batal',
            });

            if (!disetujui) return;

            try {
                const respons = await fetch(tujuan, {
                    method: 'PATCH',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    }
                });

                const data = await respons.json().catch(() => ({}));

                if (!respons.ok) {
                    notify.error(data.message || 'Status mekanik gagal diubah.', { title: 'Gagal' });

                    return;
                }

                notify.success(data.message || 'Status mekanik berhasil diubah.', { title: 'Status Diperbarui' });
                reloadAfter();
            } catch (err) {
                console.error('Error toggle mekanik:', err);
                notify.error('Gagal terhubung ke server. Silakan coba lagi.', { title: 'Koneksi Bermasalah' });
            }
        });
    });

    // --- Hapus (soft delete) ---
    document.querySelectorAll('.btn-hapus-mekanik').forEach(btn => {
        btn.addEventListener('click', async function () {
            const tujuan = this.dataset.url;
            const nama = this.dataset.nama || 'mekanik ini';
            const totalPenugasan = parseInt(this.dataset.totalPenugasan || '0', 10);

            if (!tujuan) {
                notify.error('Tautan aksi tidak ditemukan. Muat ulang halaman.', { title: 'Gagal' });

                return;
            }

            // Jelaskan konsekuensinya, terutama bahwa riwayat tetap aman.
            const pesan = totalPenugasan > 0
                ? `${nama} akan dihapus dari daftar mekanik aktif. ${totalPenugasan} riwayat pengerjaannya TETAP tersimpan dan nama beliau masih tampil pada nota pelanggan lama.`
                : `${nama} akan dihapus dari daftar mekanik. Tindakan ini tidak dapat dibatalkan dari halaman ini.`;

            const disetujui = await notify.confirm(pesan, {
                title: 'Hapus Mekanik?',
                confirmText: 'Ya, Hapus',
                cancelText: 'Batal',
                danger: true,
            });

            if (!disetujui) return;

            try {
                const respons = await fetch(tujuan, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    }
                });

                const data = await respons.json().catch(() => ({}));

                if (!respons.ok) {
                    notify.error(data.message || 'Mekanik gagal dihapus.', { title: 'Gagal' });

                    return;
                }

                notify.success(data.message || 'Mekanik berhasil dihapus.', { title: 'Mekanik Dihapus' });
                reloadAfter();
            } catch (err) {
                console.error('Error menghapus mekanik:', err);
                notify.error('Gagal terhubung ke server. Silakan coba lagi.', { title: 'Koneksi Bermasalah' });
            }
        });
    });

    // --- Tampilan Kartu / Tabel -------------------------------------------------
    // Pilihan tampilan disimpan di localStorage agar tidak berubah tiap muat ulang.
    const KUNCI_TAMPILAN_MEKANIK = 'pmm-tampilan-mekanik';
    const panelKartuMekanik = document.getElementById('tampilan-kartu-mekanik');
    const panelTabelMekanik = document.getElementById('tampilan-tabel-mekanik');
    const tombolTampilanMekanik = document.querySelectorAll('[data-tampilan-mekanik]');

    function terapkanTampilanMekanik(tampilan) {
        const pakaiTabel = tampilan === 'tabel';

        if (panelKartuMekanik) panelKartuMekanik.classList.toggle('hidden', pakaiTabel);
        if (panelTabelMekanik) panelTabelMekanik.classList.toggle('hidden', !pakaiTabel);

        tombolTampilanMekanik.forEach(btn => {
            const aktif = btn.dataset.tampilanMekanik === (pakaiTabel ? 'tabel' : 'kartu');

            btn.setAttribute('aria-pressed', aktif ? 'true' : 'false');
            btn.classList.toggle('bg-white', aktif);
            btn.classList.toggle('text-[#1F3864]', aktif);
            btn.classList.toggle('shadow-sm', aktif);
            btn.classList.toggle('text-slate-500', !aktif);
            btn.classList.toggle('hover:text-[#1F3864]', !aktif);
        });
    }

    if (panelKartuMekanik || panelTabelMekanik) {
        let tampilanTersimpan = 'kartu';

        try {
            tampilanTersimpan = localStorage.getItem(KUNCI_TAMPILAN_MEKANIK) || 'kartu';
        } catch (err) {
            // localStorage bisa diblokir; tampilan kartu tetap dipakai.
        }

        terapkanTampilanMekanik(tampilanTersimpan);

        tombolTampilanMekanik.forEach(btn => {
            btn.addEventListener('click', () => {
                const tampilan = btn.dataset.tampilanMekanik === 'tabel' ? 'tabel' : 'kartu';

                terapkanTampilanMekanik(tampilan);

                try {
                    localStorage.setItem(KUNCI_TAMPILAN_MEKANIK, tampilan);
                } catch (err) {
                    // Abaikan: pilihan tetap berlaku sampai halaman ditutup.
                }
            });
        });
    }

    // --- Aksi massal pada tampilan tabel ---
    const formBulkMekanik = document.getElementById('form-bulk-mekanik');
    const cekSemuaMekanik = document.getElementById('cek-semua-mekanik');
    const labelJumlahDipilih = document.getElementById('jumlah-dipilih-mekanik');
    const tombolBulkMekanik = document.querySelectorAll('.btn-bulk-mekanik');

    function cekBarisMekanik() {
        return Array.from(document.querySelectorAll('.cek-baris-mekanik'));
    }

    function idMekanikTerpilih() {
        return cekBarisMekanik().filter(cek => cek.checked).map(cek => cek.value);
    }

    function segarkanAksiBulkMekanik() {
        const terpilih = idMekanikTerpilih().length;
        const semua = cekBarisMekanik();

        if (labelJumlahDipilih) labelJumlahDipilih.textContent = terpilih;

        tombolBulkMekanik.forEach(btn => {
            btn.disabled = terpilih === 0;
        });

        if (cekSemuaMekanik) {
            cekSemuaMekanik.checked = semua.length > 0 && terpilih === semua.length;
            cekSemuaMekanik.indeterminate = terpilih > 0 && terpilih < semua.length;
        }
    }

    cekBarisMekanik().forEach(cek => cek.addEventListener('change', segarkanAksiBulkMekanik));

    cekSemuaMekanik?.addEventListener('change', function () {
        cekBarisMekanik().forEach(cek => {
            cek.checked = this.checked;
        });
        segarkanAksiBulkMekanik();
    });

    const teksAksiBulkMekanik = {
        aktif: {
            judul: 'Aktifkan Mekanik Terpilih?',
            pesan: 'Mekanik terpilih akan muncul kembali pada pilihan penugasan.',
            tombol: 'Ya, Aktifkan',
        },
        nonaktif: {
            judul: 'Nonaktifkan Mekanik Terpilih?',
            pesan: 'Mekanik terpilih tidak muncul pada pilihan penugasan. Mekanik yang masih bertugas otomatis dilewati.',
            tombol: 'Ya, Nonaktifkan',
        },
        hapus: {
            judul: 'Hapus Mekanik Terpilih?',
            pesan: 'Mekanik terpilih dihapus dari daftar. Riwayat pengerjaan dan namanya pada nota lama tetap tersimpan. Mekanik yang masih bertugas otomatis dilewati.',
            tombol: 'Ya, Hapus',
            danger: true,
        },
    };

    tombolBulkMekanik.forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!formBulkMekanik) return;

            const aksi = btn.dataset.aksiBulk;
            const ids = idMekanikTerpilih();
            const teks = teksAksiBulkMekanik[aksi];

            if (!teks || ids.length === 0) return;

            const disetujui = await notify.confirm(`${ids.length} mekanik dipilih. ${teks.pesan}`, {
                title: teks.judul,
                confirmText: teks.tombol,
                cancelText: 'Batal',
                danger: Boolean(teks.danger),
            });

            if (!disetujui) return;

            const dataForm = new FormData();
            dataForm.append('_token', csrfToken);
            dataForm.append('aksi', aksi);
            ids.forEach(id => dataForm.append('ids[]', id));

            btn.disabled = true;

            try {
                const respons = await fetch(formBulkMekanik.action, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: dataForm
                });

                const data = await respons.json().catch(() => ({}));

                if (!respons.ok) {
                    notify.error(data.message || 'Aksi massal gagal dijalankan.', { title: 'Gagal' });
                    segarkanAksiBulkMekanik();
                    btn.disabled = idMekanikTerpilih().length === 0;

                    return;
                }

                notify.success(data.message || 'Aksi massal berhasil dijalankan.', { title: 'Berhasil' });
                reloadAfter();
            } catch (err) {
                console.error('Error aksi massal mekanik:', err);
                notify.error('Gagal terhubung ke server. Silakan coba lagi.', { title: 'Koneksi Bermasalah' });
                segarkanAksiBulkMekanik();
            }
        });
    });

    segarkanAksiBulkMekanik();

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;

        if (modalTambahMekanik && !modalTambahMekanik.classList.contains('hidden')) {
            tutupModal(modalTambahMekanik, modalTambahMekanikCard);
        }
        if (modalEditMekanik && !modalEditMekanik.classList.contains('hidden')) {
            tutupModal(modalEditMekanik, modalEditMekanikCard);
        }
    });

    // 6. MASTER DATA SPAREPART & PEMAKAIANNYA PADA PESANAN
    const modalTambahSparepart = document.getElementById('modal-tambah-sparepart');
    const modalTambahSparepartCard = document.getElementById('modal-tambah-sparepart-card');
    const formTambahSparepart = document.getElementById('form-tambah-sparepart');

    const modalEditSparepart = document.getElementById('modal-edit-sparepart');
    const modalEditSparepartCard = document.getElementById('modal-edit-sparepart-card');
    const formEditSparepart = document.getElementById('form-edit-sparepart');

    // --- Modal Tambah Sparepart ---
    document.querySelectorAll('.btn-open-tambah-sparepart, #btn-open-tambah-sparepart').forEach(btn => {
        btn.addEventListener('click', () => {
            if (formTambahSparepart) formTambahSparepart.reset();
            bukaModal(modalTambahSparepart, modalTambahSparepartCard);
        });
    });

    document.querySelectorAll('.btn-close-tambah-sparepart').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalTambahSparepart, modalTambahSparepartCard));
    });

    if (modalTambahSparepart) {
        modalTambahSparepart.addEventListener('click', (e) => {
            if (e.target === modalTambahSparepart) tutupModal(modalTambahSparepart, modalTambahSparepartCard);
        });
    }

    if (formTambahSparepart) {
        formTambahSparepart.addEventListener('submit', async (e) => {
            e.preventDefault();

            const berhasil = await kirimForm(
                formTambahSparepart,
                'Sparepart baru berhasil ditambahkan.',
                'Sparepart Tersimpan',
                () => {
                    tutupModal(modalTambahSparepart, modalTambahSparepartCard);
                    reloadAfter();
                }
            );

            if (berhasil) formTambahSparepart.reset();
        });
    }

    // --- Modal Edit Sparepart ---
    function bukaModalEditSparepart(data) {
        if (!modalEditSparepart) return;

        const elNama = document.getElementById('edit-nama-sparepart');
        const elSatuan = document.getElementById('edit-satuan');
        const elHarga = document.getElementById('edit-harga');
        const elStok = document.getElementById('edit-stok');
        const elStokMinimal = document.getElementById('edit-stok-minimal');

        if (elNama) elNama.value = data.nama || '';
        if (elSatuan) elSatuan.value = data.satuan || '';
        if (elHarga) elHarga.value = data.harga || 0;
        if (elStok) elStok.value = data.stok || 0;
        if (elStokMinimal) elStokMinimal.value = data.stokMinimal || 0;

        // URL aksi dari route() di sisi server, bukan disusun di JS.
        if (formEditSparepart && data.url) {
            formEditSparepart.dataset.url = data.url;
            formEditSparepart.dataset.method = 'put';
        }

        bukaModal(modalEditSparepart, modalEditSparepartCard);
    }

    document.querySelectorAll('.btn-edit-sparepart').forEach(btn => {
        btn.addEventListener('click', function () {
            bukaModalEditSparepart({
                nama: this.dataset.nama,
                satuan: this.dataset.satuan,
                harga: this.dataset.harga,
                stok: this.dataset.stok,
                stokMinimal: this.dataset.stokMinimal,
                url: this.dataset.url
            });
        });
    });

    document.querySelectorAll('.btn-close-edit-sparepart').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalEditSparepart, modalEditSparepartCard));
    });

    if (modalEditSparepart) {
        modalEditSparepart.addEventListener('click', (e) => {
            if (e.target === modalEditSparepart) tutupModal(modalEditSparepart, modalEditSparepartCard);
        });
    }

    if (formEditSparepart) {
        formEditSparepart.addEventListener('submit', async (e) => {
            e.preventDefault();

            await kirimForm(
                formEditSparepart,
                'Data sparepart berhasil diperbarui.',
                'Perubahan Tersimpan',
                () => {
                    tutupModal(modalEditSparepart, modalEditSparepartCard);
                    reloadAfter();
                }
            );
        });
    }

    // --- Hapus Sparepart (master data) ---
    document.querySelectorAll('.btn-hapus-sparepart').forEach(btn => {
        btn.addEventListener('click', async function () {
            const tujuan = this.dataset.url;
            const nama = this.dataset.nama || 'sparepart ini';

            if (!tujuan) {
                notify.error('Tautan aksi tidak ditemukan. Muat ulang halaman.', { title: 'Gagal' });

                return;
            }

            const disetujui = await notify.confirm(
                `${nama} akan dihapus dari master data. Sparepart yang belum pernah dipakai tidak memengaruhi nota mana pun.`,
                {
                    title: 'Hapus Sparepart?',
                    confirmText: 'Ya, Hapus',
                    cancelText: 'Batal',
                    danger: true,
                }
            );

            if (!disetujui) return;

            try {
                const respons = await fetch(tujuan, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    }
                });

                const data = await respons.json().catch(() => ({}));

                if (!respons.ok) {
                    notify.error(data.message || 'Sparepart gagal dihapus.', { title: 'Gagal' });

                    return;
                }

                notify.success(data.message || 'Sparepart berhasil dihapus.', { title: 'Sparepart Dihapus' });
                reloadAfter();
            } catch (err) {
                console.error('Error menghapus sparepart:', err);
                notify.error('Gagal terhubung ke server. Silakan coba lagi.', { title: 'Koneksi Bermasalah' });
            }
        });
    });

    // --- Master data layanan: satu modal untuk tambah dan ubah ---
    const modalLayanan = document.getElementById('modal-layanan');
    const modalLayananCard = document.getElementById('modal-layanan-card');
    const formLayanan = document.getElementById('form-layanan');

    function bukaModalLayanan(data = null) {
        if (!modalLayanan || !formLayanan) return;

        formLayanan.reset();
        document.getElementById('modal-layanan-judul').textContent = data ? 'Ubah Layanan' : 'Tambah Layanan';
        // URL ubah dari route() di server lewat data-url tombol, bukan disusun di JS.
        formLayanan.dataset.url = data ? data.url : formLayanan.dataset.urlTambah;
        formLayanan.dataset.method = data ? 'put' : 'post';

        if (data) {
            formLayanan.elements.nama_layanan.value = data.nama || '';
            formLayanan.elements.kategori.value = data.kategori || '';
            formLayanan.elements.harga_jasa.value = data.harga || '';
            formLayanan.elements.estimasi_menit.value = data.estimasi || '';
            document.getElementById('layanan-aktif').checked = data.aktif === '1';
        }

        bukaModal(modalLayanan, modalLayananCard);
    }

    document.querySelectorAll('.btn-open-tambah-layanan').forEach(btn => {
        btn.addEventListener('click', () => bukaModalLayanan());
    });

    document.querySelectorAll('.btn-edit-layanan').forEach(btn => {
        btn.addEventListener('click', function () {
            bukaModalLayanan({ ...this.dataset });
        });
    });

    document.querySelectorAll('.btn-close-layanan').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalLayanan, modalLayananCard));
    });

    if (modalLayanan) {
        modalLayanan.addEventListener('click', (e) => {
            if (e.target === modalLayanan) tutupModal(modalLayanan, modalLayananCard);
        });
    }

    if (formLayanan) {
        formLayanan.addEventListener('submit', async (e) => {
            e.preventDefault();

            await kirimForm(formLayanan, 'Layanan berhasil disimpan.', 'Layanan Tersimpan', () => {
                tutupModal(modalLayanan, modalLayananCard);
                reloadAfter();
            });
        });
    }

    document.querySelectorAll('.btn-toggle-layanan').forEach(btn => {
        btn.addEventListener('click', function () {
            const nama = this.dataset.nama || 'layanan ini';
            const aktif = this.dataset.aktif === '1';
            kirimAksiPesanan(this, {
                pesan: () => aktif
                    ? `${nama} tidak akan ditawarkan untuk pesanan baru. Pesanan yang sudah ada tidak berubah.`
                    : `${nama} akan ditawarkan lagi di aplikasi dan form pesanan.`,
                judulKonfirmasi: aktif ? 'Nonaktifkan Layanan?' : 'Aktifkan Layanan?',
                teksKonfirmasi: aktif ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan',
                pesanSukses: 'Status layanan diperbarui.',
                judulSukses: 'Layanan Diperbarui',
                pesanGagal: 'Status layanan gagal diubah.',
                logGalat: 'Error mengubah status layanan:',
            });
        });
    });

    document.querySelectorAll('.btn-hapus-layanan').forEach(btn => {
        btn.addEventListener('click', function () {
            const nama = this.dataset.nama || 'layanan ini';
            kirimAksiPesanan(this, {
                metode: 'DELETE',
                pesan: () => `${nama} akan dihapus dari master data. Layanan ini belum pernah dipesan, jadi tidak ada nota yang terpengaruh.`,
                judulKonfirmasi: 'Hapus Layanan?',
                teksKonfirmasi: 'Ya, Hapus',
                pesanSukses: 'Layanan berhasil dihapus.',
                judulSukses: 'Layanan Dihapus',
                pesanGagal: 'Layanan gagal dihapus.',
                logGalat: 'Error menghapus layanan:',
            });
        });
    });

    // --- Master data pemasok: satu modal untuk tambah dan ubah ---
    const modalPemasok = document.getElementById('modal-pemasok');
    const modalPemasokCard = document.getElementById('modal-pemasok-card');
    const formPemasok = document.getElementById('form-pemasok');

    function bukaModalPemasok(data = null) {
        if (!modalPemasok || !formPemasok) return;

        formPemasok.reset();
        document.getElementById('modal-pemasok-judul').textContent = data ? 'Ubah Pemasok' : 'Tambah Pemasok';
        formPemasok.dataset.url = data ? data.url : formPemasok.dataset.urlTambah;
        formPemasok.dataset.method = data ? 'put' : 'post';

        if (data) {
            formPemasok.elements.nama.value = data.nama || '';
            formPemasok.elements.no_hp.value = data.noHp || '';
            formPemasok.elements.komisi_persen.value = data.komisi || '0';
            formPemasok.elements.alamat.value = data.alamat || '';
            formPemasok.elements.catatan.value = data.catatan || '';
            document.getElementById('pemasok-aktif').checked = data.aktif === '1';
        }

        bukaModal(modalPemasok, modalPemasokCard);
    }

    document.querySelectorAll('.btn-open-tambah-pemasok').forEach(btn => {
        btn.addEventListener('click', () => bukaModalPemasok());
    });

    document.querySelectorAll('.btn-edit-pemasok').forEach(btn => {
        btn.addEventListener('click', function () {
            bukaModalPemasok({ ...this.dataset });
        });
    });

    document.querySelectorAll('.btn-close-pemasok').forEach(btn => {
        btn.addEventListener('click', () => tutupModal(modalPemasok, modalPemasokCard));
    });

    if (modalPemasok) {
        modalPemasok.addEventListener('click', (e) => {
            if (e.target === modalPemasok) tutupModal(modalPemasok, modalPemasokCard);
        });
    }

    if (formPemasok) {
        formPemasok.addEventListener('submit', async (e) => {
            e.preventDefault();

            await kirimForm(formPemasok, 'Pemasok berhasil disimpan.', 'Pemasok Tersimpan', () => {
                tutupModal(modalPemasok, modalPemasokCard);
                reloadAfter();
            });
        });
    }

    document.querySelectorAll('.btn-toggle-pemasok').forEach(btn => {
        btn.addEventListener('click', function () {
            const nama = this.dataset.nama || 'pemasok ini';
            const aktif = this.dataset.aktif === '1';
            kirimAksiPesanan(this, {
                pesan: () => aktif
                    ? `${nama} tidak akan muncul di form pembelian baru. Riwayat pembelian tidak berubah.`
                    : `${nama} akan muncul lagi di form pembelian.`,
                judulKonfirmasi: aktif ? 'Nonaktifkan Pemasok?' : 'Aktifkan Pemasok?',
                teksKonfirmasi: aktif ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan',
                pesanSukses: 'Status pemasok diperbarui.',
                judulSukses: 'Pemasok Diperbarui',
                pesanGagal: 'Status pemasok gagal diubah.',
                logGalat: 'Error mengubah status pemasok:',
            });
        });
    });

    document.querySelectorAll('.btn-hapus-pemasok').forEach(btn => {
        btn.addEventListener('click', function () {
            const nama = this.dataset.nama || 'pemasok ini';
            kirimAksiPesanan(this, {
                metode: 'DELETE',
                pesan: () => `${nama} akan dihapus dari master pemasok. Hanya pemasok tanpa riwayat pembelian yang bisa dihapus.`,
                judulKonfirmasi: 'Hapus Pemasok?',
                teksKonfirmasi: 'Ya, Hapus',
                pesanSukses: 'Pemasok berhasil dihapus.',
                judulSukses: 'Pemasok Dihapus',
                pesanGagal: 'Pemasok gagal dihapus.',
                logGalat: 'Error menghapus pemasok:',
            });
        });
    });

    // --- Catat pemakaian sparepart pada pesanan ---
    const formCatatSparepart = document.getElementById('form-catat-sparepart');
    if (formCatatSparepart) {
        const inputSparepart = document.getElementById('catat-id-sparepart');
        let daftarSparepart = [];
        try {
            daftarSparepart = JSON.parse(document.getElementById('data-sparepart-pesanan')?.textContent || '[]');
        } catch (err) {
            console.error('Data sparepart tidak terbaca:', err);
        }

        pasangPilihCari({
            id: 'pilih-sparepart',
            inputNilai: inputSparepart,
            data: daftarSparepart,
            teksCari: s => s.nama,
            judul: s => s.nama,
            info: s => `${s.harga}/${s.satuan} · stok ${s.stok}`,
            labelTerpilih: s => `${s.nama} · ${s.harga}/${s.satuan} · stok ${s.stok}`,
            teksKosong: 'Sparepart tidak ditemukan',
        });

        formCatatSparepart.addEventListener('submit', async (e) => {
            e.preventDefault();

            if (!inputSparepart?.value) {
                notify.warning('Pilih sparepart terlebih dahulu.', { title: 'Sparepart Belum Dipilih' });
                return;
            }

            await kirimForm(
                formCatatSparepart,
                'Pemakaian sparepart berhasil dicatat.',
                'Pemakaian Dicatat',
                reloadAfter
            );
        });
    }

    // --- Jasa tambahan saat dikerjakan: dikirim ke pelanggan untuk disetujui ---
    const formJasaTambahan = document.getElementById('form-jasa-tambahan');
    if (formJasaTambahan) {
        const inputJasa = document.getElementById('jasa-id-layanan');
        let daftarJasa = [];
        try {
            daftarJasa = JSON.parse(document.getElementById('data-jasa-tambahan')?.textContent || '[]');
        } catch (err) {
            console.error('Data jasa tidak terbaca:', err);
        }

        pasangPilihCari({
            id: 'pilih-jasa',
            inputNilai: inputJasa,
            data: daftarJasa,
            teksCari: j => `${j.nama} ${j.kategori ?? ''}`,
            judul: j => j.nama,
            info: j => `${j.harga} · ${j.kategori ?? 'tanpa kategori'}`,
            labelTerpilih: j => `${j.nama} · ${j.harga}`,
            teksKosong: 'Jasa tidak ditemukan',
        });

        formJasaTambahan.addEventListener('submit', async (e) => {
            e.preventDefault();

            if (!inputJasa?.value) {
                notify.warning('Pilih jasa terlebih dahulu.', { title: 'Jasa Belum Dipilih' });
                return;
            }

            await kirimForm(formJasaTambahan, 'Jasa tambahan dikirim ke pelanggan.', 'Jasa Tambahan Dicatat', reloadAfter);
        });
    }

    document.querySelectorAll('.btn-batal-jasa').forEach(btn => {
        btn.addEventListener('click', function () {
            const nama = this.dataset.nama || 'jasa ini';
            kirimAksiPesanan(this, {
                metode: 'DELETE',
                pesan: () => `Jasa tambahan ${nama} dibatalkan dan tidak ditagihkan. Total biaya menyesuaikan.`,
                judulKonfirmasi: 'Batalkan Jasa Tambahan?',
                teksKonfirmasi: 'Ya, Batalkan',
                pesanSukses: 'Jasa tambahan dibatalkan.',
                judulSukses: 'Jasa Dibatalkan',
                pesanGagal: 'Jasa tambahan gagal dibatalkan.',
                logGalat: 'Error membatalkan jasa tambahan:',
            });
        });
    });

    // --- Catat pembayaran lunas pada pesanan selesai ---
    const formCatatPembayaran = document.getElementById('form-catat-pembayaran');
    if (formCatatPembayaran) {
        formCatatPembayaran.addEventListener('submit', async (e) => {
            e.preventDefault();

            await kirimForm(
                formCatatPembayaran,
                'Pembayaran berhasil dicatat.',
                'Pembayaran Dicatat',
                reloadAfter
            );
        });
    }

    // --- Batalkan catatan pembayaran yang salah (alasan wajib), lalu catat ulang ---
    const formBatalBayar = document.getElementById('form-batal-pembayaran');
    formBatalBayar?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!formBatalBayar.reportValidity()) return;

        const yakin = await notify.confirm(
            'Catatan pembayaran ini dibatalkan dan status kembali "Belum dibayar". Data lama tetap tersimpan di riwayat. Setelah itu catat ulang dengan metode yang benar.',
            { title: 'Batalkan Pembayaran?', confirmText: 'Ya, Batalkan', cancelText: 'Tidak', danger: true }
        );
        if (!yakin) return;

        await kirimForm(formBatalBayar, 'Catatan pembayaran dibatalkan.', 'Pembayaran Dibatalkan', reloadAfter);
    });

    // --- Batalkan pemakaian (stok dikembalikan) ---
    document.querySelectorAll('.btn-hapus-pemakaian').forEach(btn => {
        btn.addEventListener('click', async function () {
            const tujuan = this.dataset.url;
            const nama = this.dataset.nama || 'sparepart ini';
            const jumlah = this.dataset.jumlah || '0';
            const satuan = this.dataset.satuan || '';

            if (!tujuan) {
                notify.error('Tautan aksi tidak ditemukan. Muat ulang halaman.', { title: 'Gagal' });

                return;
            }

            const disetujui = await notify.confirm(
                `Pemakaian ${nama} sebanyak ${jumlah} ${satuan} akan dibatalkan. Stok dikembalikan bila sparepart sudah dipakai, dan total biaya pesanan menyesuaikan.`,
                {
                    title: 'Batalkan Pemakaian?',
                    confirmText: 'Ya, Batalkan',
                    cancelText: 'Tidak',
                    danger: true,
                }
            );

            if (!disetujui) return;

            try {
                const respons = await fetch(tujuan, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    }
                });

                const data = await respons.json().catch(() => ({}));

                if (!respons.ok) {
                    notify.error(data.message || 'Pemakaian gagal dibatalkan.', { title: 'Gagal' });

                    return;
                }

                notify.success(data.message || 'Pemakaian dibatalkan dan stok dikembalikan.', {
                    title: 'Pemakaian Dibatalkan'
                });
                reloadAfter();
            } catch (err) {
                console.error('Error membatalkan pemakaian:', err);
                notify.error('Gagal terhubung ke server. Silakan coba lagi.', { title: 'Koneksi Bermasalah' });
            }
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;

        if (modalTambahSparepart && !modalTambahSparepart.classList.contains('hidden')) {
            tutupModal(modalTambahSparepart, modalTambahSparepartCard);
        }
        if (modalEditSparepart && !modalEditSparepart.classList.contains('hidden')) {
            tutupModal(modalEditSparepart, modalEditSparepartCard);
        }
    });

    // FORM BUAT / UBAH PESANAN (halaman pesanan.create & pesanan.edit)
    const formPesanan = document.getElementById('form-pesanan');

    if (formPesanan) {
        const inputPelanggan = document.getElementById('pesanan-pelanggan');
        const selectMobil = document.getElementById('pesanan-mobil');
        let daftarPelanggan = [];

        try {
            daftarPelanggan = JSON.parse(document.getElementById('data-pelanggan-pesanan')?.textContent || '[]');
        } catch (err) {
            console.error('Data pelanggan tidak terbaca:', err);
        }

        const tambahOpsi = (select, value, label) => {
            const opsi = document.createElement('option');
            opsi.value = value;
            opsi.textContent = label;
            select.appendChild(opsi);

            return opsi;
        };

        // Pilihan mobil mengikuti pelanggan terpilih; label disusun lewat
        // textContent agar nama/plat dari database tidak dieksekusi sebagai HTML.
        const isiPilihanMobil = () => {
            if (!selectMobil) return;

            const pelanggan = daftarPelanggan.find(p => String(p.id) === String(inputPelanggan?.value));
            const terpilih = selectMobil.dataset.terpilih || '';

            selectMobil.replaceChildren();

            if (!pelanggan) {
                tambahOpsi(selectMobil, '', 'Pilih pelanggan terlebih dahulu');
                return;
            }

            if (pelanggan.mobil.length === 0) {
                tambahOpsi(selectMobil, '', 'Pelanggan ini belum mendaftarkan mobil');
                return;
            }

            tambahOpsi(selectMobil, '', 'Pilih mobil');
            pelanggan.mobil.forEach(m => {
                const opsi = tambahOpsi(selectMobil, m.id, m.label);
                opsi.selected = String(m.id) === terpilih || pelanggan.mobil.length === 1;
            });
        };

        inputPelanggan?.addEventListener('change', () => {
            selectMobil.dataset.terpilih = '';
            isiPilihanMobil();
        });
        isiPilihanMobil();

        // Dropdown pelanggan dengan pencarian (hanya di halaman buat pesanan).
        pasangPilihCari({
            id: 'pilih-pelanggan',
            inputNilai: inputPelanggan,
            data: daftarPelanggan,
            teksCari: p => [p.nama, p.no_hp, ...p.mobil.map(m => m.label)].join(' '),
            judul: p => p.nama,
            info: p => [p.no_hp, `${p.mobil.length} mobil`].join(' · '),
            labelTerpilih: p => `${p.nama} · ${p.no_hp}`,
            teksKosong: 'Pelanggan tidak ditemukan',
        });

        // Jumlah hanya aktif untuk layanan yang dicentang; input disabled
        // tidak ikut terkirim sehingga baris kosong tidak sampai ke server.
        formPesanan.querySelectorAll('.cek-layanan').forEach(cek => {
            cek.addEventListener('change', () => {
                const jumlah = cek.closest('.baris-layanan')?.querySelector('.jumlah-layanan');
                if (jumlah) jumlah.disabled = !cek.checked;
            });
        });

        formPesanan.addEventListener('submit', async (e) => {
            e.preventDefault();

            if (!inputPelanggan?.value) {
                notify.warning('Pilih pelanggan terlebih dahulu.', { title: 'Pelanggan Belum Dipilih' });
                return;
            }

            const tombol = formPesanan.querySelector('button[type="submit"]');
            if (tombol) tombol.disabled = true;

            const berhasil = await kirimForm(
                formPesanan,
                'Pesanan berhasil disimpan.',
                'Pesanan Tersimpan',
                (data) => {
                    window.setTimeout(() => {
                        if (data.redirect) {
                            window.location.href = data.redirect;
                        } else {
                            window.location.reload();
                        }
                    }, 1100);
                }
            );

            // Tombol tetap terkunci saat berhasil agar tidak terkirim dua kali
            // sebelum halaman berpindah.
            if (!berhasil && tombol) tombol.disabled = false;
        });
    }

    // 4. FILTER PANEL (DROPDOWN IKON PADA TABEL)
    /**
     * Buka/tutup panel filter: hanya satu terbuka, menutup saat klik di luar
     * atau Esc, mengikuti perilaku modal yang sudah ada.
     */
    const panelFilter = document.querySelectorAll('[data-filter-panel]');

    function tutupSemuaFilter(kecuali) {
        panelFilter.forEach(panel => {
            if (panel === kecuali) return;

            const menu = panel.querySelector('[data-filter-menu]');
            const tombol = panel.querySelector('[data-filter-toggle]');
            const chevron = panel.querySelector('[data-filter-chevron]');

            if (menu) menu.hidden = true;
            if (tombol) tombol.setAttribute('aria-expanded', 'false');
            if (chevron) chevron.classList.remove('rotate-180');
        });
    }

    panelFilter.forEach(panel => {
        const tombol = panel.querySelector('[data-filter-toggle]');
        const menu = panel.querySelector('[data-filter-menu]');
        const chevron = panel.querySelector('[data-filter-chevron]');

        if (!tombol || !menu) return;

        tombol.addEventListener('click', function (e) {
            e.stopPropagation();

            const akanTerbuka = menu.hidden;

            tutupSemuaFilter(panel);

            menu.hidden = !akanTerbuka;
            tombol.setAttribute('aria-expanded', akanTerbuka ? 'true' : 'false');
            if (chevron) chevron.classList.toggle('rotate-180', akanTerbuka);
        });

        // Klik di dalam panel tidak boleh menutupnya.
        menu.addEventListener('click', (e) => e.stopPropagation());
    });

    if (panelFilter.length > 0) {
        document.addEventListener('click', () => tutupSemuaFilter(null));

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') tutupSemuaFilter(null);
        });
    }

    // 5. KONTROL HEADER MOBILE: drawer sidebar, bar pencarian, menu akun.
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebar-overlay');
    const tombolSidebar = document.getElementById('btn-buka-sidebar');

    /** Kelas Tailwind yang menggeser drawer keluar layar (hanya < lg). */
    const KELAS_DRAWER_TERTUTUP = 'max-lg:-translate-x-full';

    /** Apakah viewport sedang memakai tata letak drawer (< lg = 1024px). */
    function modeDrawer() {
        return window.matchMedia('(max-width: 1023.98px)').matches;
    }

    function tutupSidebar() {
        if (!sidebar) return;

        sidebar.classList.add(KELAS_DRAWER_TERTUTUP);
        if (sidebarOverlay) sidebarOverlay.hidden = true;
        if (tombolSidebar) tombolSidebar.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('max-lg:overflow-hidden');
    }

    function bukaSidebar() {
        if (!sidebar) return;

        sidebar.classList.remove(KELAS_DRAWER_TERTUTUP);
        if (sidebarOverlay) sidebarOverlay.hidden = false;
        if (tombolSidebar) tombolSidebar.setAttribute('aria-expanded', 'true');
        document.body.classList.add('max-lg:overflow-hidden');
    }

    if (sidebar && tombolSidebar) {
        tombolSidebar.addEventListener('click', function () {
            if (sidebar.classList.contains(KELAS_DRAWER_TERTUTUP)) {
                bukaSidebar();
            } else {
                tutupSidebar();
            }
        });

        // Ketuk latar gelap = tutup drawer.
        sidebarOverlay?.addEventListener('click', tutupSidebar);

        // Memilih menu langsung menutup drawer agar konten segera terlihat.
        sidebar.addEventListener('click', function (e) {
            if (modeDrawer() && e.target.closest('a[href]')) {
                tutupSidebar();
            }
        });

        // Kembali ke tata letak desktop: pastikan drawer tidak tertinggal
        // dalam keadaan tergeser atau mengunci scroll halaman.
        window.addEventListener('resize', function () {
            if (!modeDrawer()) {
                sidebar.classList.remove(KELAS_DRAWER_TERTUTUP);
                if (sidebarOverlay) sidebarOverlay.hidden = true;
                document.body.classList.remove('max-lg:overflow-hidden');
            }
        });
    }

    // ---- Bar pencarian mobile: tombol ikon membuka/menutup panel ----
    const tombolCari = document.getElementById('btn-buka-cari');
    const panelCari = document.getElementById('pencarian-global-mobile');

    if (tombolCari && panelCari) {
        tombolCari.addEventListener('click', function () {
            const akanTerbuka = panelCari.hidden;

            panelCari.hidden = !akanTerbuka;
            tombolCari.setAttribute('aria-expanded', akanTerbuka ? 'true' : 'false');

            if (akanTerbuka) {
                panelCari.querySelector('input[type="search"]')?.focus();
            }
        });
    }

    // ---- Pencarian global: autocomplete pesanan (debounce + loading + kosong) ----
    const formCariGlobal = document.getElementById('pencarian-global');
    const inputCariGlobal = document.getElementById('cari-pesanan');
    const panelCariGlobal = document.getElementById('hasil-pencarian-global');

    if (formCariGlobal && inputCariGlobal && panelCariGlobal) {
        const JEDA_CARI = 350;
        const MIN_KARAKTER = 2;

        let kataKunci = '';
        let hasilTerakhir = [];
        let indeksAktif = -1;
        let timerCari = null;
        let pengendaliPermintaan = null;

        function tutupPanelCari() {
            panelCariGlobal.hidden = true;
            panelCariGlobal.replaceChildren();
            inputCariGlobal.setAttribute('aria-expanded', 'false');
            inputCariGlobal.removeAttribute('aria-activedescendant');
            indeksAktif = -1;
        }

        function bukaPanelCari() {
            panelCariGlobal.hidden = false;
            inputCariGlobal.setAttribute('aria-expanded', 'true');
        }

        function buatPesanPanel(teks, memuat = false) {
            hasilTerakhir = [];
            indeksAktif = -1;
            inputCariGlobal.removeAttribute('aria-activedescendant');
            panelCariGlobal.replaceChildren();

            const li = document.createElement('li');
            li.setAttribute('role', 'presentation');
            li.className = 'flex items-center gap-2 px-3.5 py-3 text-xs text-slate-500';

            if (memuat) {
                const spinner = document.createElement('span');
                spinner.className = 'w-3.5 h-3.5 rounded-full border-2 border-slate-300 border-t-[#1F3864] animate-spin';
                spinner.setAttribute('aria-hidden', 'true');
                li.appendChild(spinner);
            }

            li.appendChild(document.createTextNode(teks));
            panelCariGlobal.appendChild(li);
            bukaPanelCari();
        }

        function sorotOpsi(indeks) {
            const opsi = [...panelCariGlobal.querySelectorAll('[role="option"]')];

            opsi.forEach((li, i) => {
                const aktif = i === indeks;
                li.setAttribute('aria-selected', aktif ? 'true' : 'false');
                li.firstElementChild?.classList.toggle('bg-slate-100', aktif);
            });

            indeksAktif = indeks;
            const terpilih = opsi[indeks];

            if (terpilih) {
                inputCariGlobal.setAttribute('aria-activedescendant', terpilih.id);
                terpilih.scrollIntoView({ block: 'nearest' });
            }
        }

        function renderHasil(hasil, kata) {
            panelCariGlobal.replaceChildren();
            hasilTerakhir = hasil;
            indeksAktif = -1;
            inputCariGlobal.removeAttribute('aria-activedescendant');

            if (hasil.length === 0) {
                buatPesanPanel(`Tidak ditemukan hasil untuk “${kata}”. Periksa ejaan atau coba kata kunci lain.`);

                return;
            }

            hasil.forEach((item, i) => {
                const li = document.createElement('li');
                li.id = `hasil-pencarian-global-item-${i}`;
                li.setAttribute('role', 'option');
                li.setAttribute('aria-selected', 'false');

                const tautan = document.createElement('a');
                tautan.href = item.url;
                tautan.className = 'flex flex-col gap-0.5 px-3.5 py-2.5 transition-colors hover:bg-slate-50 focus:outline-none focus:bg-slate-100';

                const barisAtas = document.createElement('span');
                barisAtas.className = 'flex items-center justify-between gap-3';

                const kode = document.createElement('span');
                kode.className = 'font-bold text-xs text-[#1F3864]';
                kode.textContent = item.kode;

                const chip = document.createElement('span');
                chip.className = `inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border ${item.chip || 'bg-slate-100 text-slate-600 border-slate-200'}`;
                chip.textContent = item.label_status;

                barisAtas.append(kode, chip);

                const detail = document.createElement('span');
                detail.className = 'text-[11px] text-slate-500 truncate';
                detail.textContent = `${item.pelanggan} · ${item.plat}${item.waktu ? ' · ' + item.waktu : ''}`;

                tautan.append(barisAtas, detail);
                li.appendChild(tautan);
                panelCariGlobal.appendChild(li);
            });

            const liSemua = document.createElement('li');
            liSemua.setAttribute('role', 'presentation');
            liSemua.className = 'border-t border-slate-100';

            const tautanSemua = document.createElement('a');
            const url = new URL(formCariGlobal.action, window.location.origin);
            url.searchParams.set('q', kata);
            tautanSemua.href = url.toString();
            tautanSemua.className = 'block px-3.5 py-2.5 text-xs font-semibold text-[#1F3864] hover:bg-slate-50';
            tautanSemua.textContent = 'Lihat semua hasil di daftar pesanan';

            liSemua.appendChild(tautanSemua);
            panelCariGlobal.appendChild(liSemua);
            bukaPanelCari();
        }

        async function ambilHasil(kata) {
            pengendaliPermintaan?.abort();
            const pengendali = new AbortController();
            pengendaliPermintaan = pengendali;

            buatPesanPanel('Mencari pesanan…', true);

            try {
                const respons = await fetch(`/admin/cari?q=${encodeURIComponent(kata)}`, {
                    headers: { 'Accept': 'application/json' },
                    signal: pengendali.signal
                });

                if (!respons.ok) throw new Error(`HTTP ${respons.status}`);

                const data = await respons.json();

                if (kata !== kataKunci) return;

                renderHasil(Array.isArray(data.hasil) ? data.hasil : [], kata);
            } catch (err) {
                if (err.name === 'AbortError' || kata !== kataKunci) return;

                buatPesanPanel('Gagal memuat hasil pencarian. Silakan coba lagi.');
            }
        }

        inputCariGlobal.addEventListener('input', function () {
            kataKunci = this.value.trim();
            clearTimeout(timerCari);

            if (kataKunci.length < MIN_KARAKTER) {
                pengendaliPermintaan?.abort();
                tutupPanelCari();

                return;
            }

            timerCari = setTimeout(() => ambilHasil(kataKunci), JEDA_CARI);
        });

        inputCariGlobal.addEventListener('keydown', function (e) {
            if (panelCariGlobal.hidden) return;

            const jumlah = hasilTerakhir.length;

            if (e.key === 'ArrowDown' && jumlah > 0) {
                e.preventDefault();
                sorotOpsi((indeksAktif + 1) % jumlah);
            } else if (e.key === 'ArrowUp' && jumlah > 0) {
                e.preventDefault();
                sorotOpsi(indeksAktif <= 0 ? jumlah - 1 : indeksAktif - 1);
            } else if (e.key === 'Enter' && indeksAktif >= 0) {
                e.preventDefault();
                window.location.href = hasilTerakhir[indeksAktif].url;
            } else if (e.key === 'Escape') {
                tutupPanelCari();
            }
        });

        inputCariGlobal.addEventListener('focus', function () {
            if (kataKunci.length >= MIN_KARAKTER && hasilTerakhir.length > 0 && panelCariGlobal.hidden) {
                renderHasil(hasilTerakhir, kataKunci);
            }
        });

        document.addEventListener('click', function (e) {
            if (!formCariGlobal.contains(e.target)) tutupPanelCari();
        });
    }

    // ---- Menu akun: dropdown Profil + Keluar ----
    const menuAkun = document.querySelector('[data-akun-menu]');

    if (menuAkun) {
        const tombolAkun = menuAkun.querySelector('[data-akun-toggle]');
        const panelAkun = menuAkun.querySelector('[data-akun-panel]');
        const chevronAkun = menuAkun.querySelector('[data-akun-chevron]');

        function tutupMenuAkun() {
            if (!panelAkun) return;

            panelAkun.hidden = true;
            tombolAkun?.setAttribute('aria-expanded', 'false');
            chevronAkun?.classList.remove('rotate-180');
        }

        tombolAkun?.addEventListener('click', function (e) {
            e.stopPropagation();

            const akanTerbuka = panelAkun.hidden;

            panelAkun.hidden = !akanTerbuka;
            tombolAkun.setAttribute('aria-expanded', akanTerbuka ? 'true' : 'false');
            chevronAkun?.classList.toggle('rotate-180', akanTerbuka);
        });

        // Klik di dalam panel tidak menutupnya (mis. form logout).
        panelAkun?.addEventListener('click', (e) => e.stopPropagation());

        document.addEventListener('click', tutupMenuAkun);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') tutupMenuAkun();
        });
    }

    // Esc menutup drawer sidebar (setara menekan latar gelap).
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar && !sidebar.classList.contains(KELAS_DRAWER_TERTUTUP)) {
            tutupSidebar();
        }
    });

    // 4. CAROUSEL INFORMASI FITUR LOGIN
    const carouselContainer = document.getElementById('login-carousel');
    if (carouselContainer) {
        const slides = carouselContainer.querySelectorAll('[data-carousel-slide]');
        const dots = carouselContainer.querySelectorAll('[data-carousel-dot]');
        const indexEl = document.getElementById('carousel-current-index');
        let currentIndex = 0;
        let timer = null;

        function goToSlide(index) {
            slides.forEach((slide, i) => {
                if (i === index) {
                    slide.classList.remove('opacity-0', 'pointer-events-none', 'translate-x-8', '-translate-x-8');
                    slide.classList.add('opacity-100', 'pointer-events-auto', 'translate-x-0');
                } else {
                    slide.classList.remove('opacity-100', 'pointer-events-auto', 'translate-x-0');
                    slide.classList.add('opacity-0', 'pointer-events-none', i < index ? '-translate-x-8' : 'translate-x-8');
                }
            });

            dots.forEach((dot, i) => {
                if (i === index) {
                    dot.classList.remove('w-2', 'bg-white/30');
                    dot.classList.add('w-6', 'bg-[#E5A919]');
                } else {
                    dot.classList.remove('w-6', 'bg-[#E5A919]');
                    dot.classList.add('w-2', 'bg-white/30');
                }
            });

            if (indexEl) {
                indexEl.textContent = String(index + 1).padStart(2, '0');
            }

            currentIndex = index;
        }

        function nextSlide() {
            const next = (currentIndex + 1) % slides.length;
            goToSlide(next);
        }

        function startTimer() {
            stopTimer();
            timer = setInterval(nextSlide, 4000);
        }

        function stopTimer() {
            if (timer) {
                clearInterval(timer);
                timer = null;
            }
        }

        dots.forEach((dot, i) => {
            dot.addEventListener('click', () => {
                goToSlide(i);
                startTimer();
            });
        });

        carouselContainer.addEventListener('mouseenter', stopTimer);
        carouselContainer.addEventListener('mouseleave', startTimer);

        // Inisialisasi slide pertama
        goToSlide(0);
        startTimer();
    }

    // PELANGGAN: ubah dan hapus data akun pelanggan
    const modalEditPelanggan = document.getElementById('modal-edit-pelanggan');
    const formEditPelanggan = document.getElementById('form-edit-pelanggan');

    if (modalEditPelanggan && formEditPelanggan) {
        const kartuEditPelanggan = document.getElementById('modal-edit-pelanggan-card');

        document.querySelectorAll('.btn-edit-pelanggan').forEach(btn => {
            btn.addEventListener('click', () => {
                formEditPelanggan.dataset.url = btn.dataset.url;
                formEditPelanggan.elements.nama.value = btn.dataset.nama || '';
                formEditPelanggan.elements.email.value = btn.dataset.email || '';
                formEditPelanggan.elements.no_hp.value = btn.dataset.noHp || '';
                formEditPelanggan.elements.alamat.value = btn.dataset.alamat || '';
                // Password lama tidak pernah dikirim ke halaman; kolom ini selalu mulai kosong.
                formEditPelanggan.elements.password.value = '';
                bukaModal(modalEditPelanggan, kartuEditPelanggan);
            });
        });
        document.querySelectorAll('.btn-close-edit-pelanggan').forEach(btn =>
            btn.addEventListener('click', () => tutupModal(modalEditPelanggan, kartuEditPelanggan)));

        formEditPelanggan.addEventListener('submit', async (e) => {
            e.preventDefault();
            const tombol = formEditPelanggan.querySelector('button[type="submit"]');
            if (tombol) tombol.disabled = true;
            const berhasil = await kirimForm(formEditPelanggan, 'Data pelanggan diperbarui.', 'Tersimpan', () => {
                tutupModal(modalEditPelanggan, kartuEditPelanggan);
                reloadAfter();
            });
            if (!berhasil && tombol) tombol.disabled = false;
        });
    }

    document.querySelectorAll('.btn-hapus-pelanggan').forEach(btn => {
        btn.addEventListener('click', async () => {
            const nama = btn.dataset.nama || 'pelanggan ini';
            const jumlahMobil = parseInt(btn.dataset.jumlahMobil || '0', 10);
            const pesan = jumlahMobil > 0
                ? `Akun ${nama} beserta ${jumlahMobil} mobil terdaftarnya akan dihapus. Pelanggan harus mendaftar ulang untuk memakai aplikasi.`
                : `Akun ${nama} akan dihapus. Pelanggan harus mendaftar ulang untuk memakai aplikasi.`;

            const disetujui = await notify.confirm(pesan, {
                title: 'Hapus Akun Pelanggan?',
                confirmText: 'Ya, Hapus',
                cancelText: 'Batal',
                danger: true,
            });
            if (!disetujui) return;

            btn.disabled = true;
            try {
                const respons = await fetch(btn.dataset.url, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                });
                const data = await respons.json().catch(() => ({}));
                if (!respons.ok) {
                    notify.error(data.message || 'Akun gagal dihapus.', { title: 'Gagal' });
                    btn.disabled = false;
                    return;
                }
                notify.success(data.message || 'Akun dihapus.', { title: 'Akun Dihapus' });
                reloadAfter();
            } catch (err) {
                console.error('Error menghapus pelanggan:', err);
                notify.error('Gagal terhubung ke server. Silakan coba lagi.', { title: 'Koneksi Bermasalah' });
                btn.disabled = false;
            }
        });
    });

});
