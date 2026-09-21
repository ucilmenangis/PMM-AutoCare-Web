/**
 * PMM AutoCare — JavaScript Interaktivitas Dashboard Admin
 * - Logika Modal Popup Terima / Tolak Pesanan & Penugasan Mekanik
 * - Logika Modal Popup Manajemen Slot & Jadwal Servis (Modul Schedule)
 *
 * Notifikasi & konfirmasi memakai komponen global `PMMAlert`
 * (resources/views/popup/alert.blade.php). Bila partial itu belum
 * di-include di halaman, otomatis jatuh kembali ke dialog bawaan browser.
 */

document.addEventListener('DOMContentLoaded', () => {

    /**
     * Token CSRF dari <meta name="csrf-token"> di layout.
     *
     * Dipakai bersama oleh seluruh permintaan fetch (form pesanan, modal slot,
     * dan toggle slot). Tanpa token ini Laravel membalas 419.
     */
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

    /**
     * Muat ulang halaman setelah popup sempat terbaca pengguna.
     *
     * @param {number} [delay] jeda sebelum reload (ms)
     */
    function reloadAfter(delay = 1100) {
        window.setTimeout(() => window.location.reload(), delay);
    }

    // ============================================================
    // 1. MODAL PROSES PESANAN (TERIMA / TOLAK)
    // ============================================================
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

    function openModalPesanan(data) {
        if (!modalPesanan) return;

        const { id, kode, pelanggan, terimaUrl, tolakUrl } = data;

        if (pesananKodeEl) pesananKodeEl.textContent = kode || `PMM-${id}`;
        if (pesananPelangganEl) pesananPelangganEl.textContent = pelanggan || 'Pelanggan';
        if (inputTerimaId) inputTerimaId.value = id;
        if (inputTolakId) inputTolakId.value = id;

        // URL aksi berasal dari route() di sisi server (bukan disusun di JS),
        // sehingga tetap benar apa pun bentuk kunci primernya.
        if (formTerima && terimaUrl) formTerima.action = terimaUrl;
        if (formTolak && tolakUrl) formTolak.action = tolakUrl;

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
                tolakUrl: this.dataset.tolakUrl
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

    // ============================================================
    // 2. MODAL MANAJEMEN SLOT (TAMBAH & EDIT SLOT)
    // ============================================================
    const modalTambahSlot = document.getElementById('modal-tambah-slot');
    const modalTambahCard = document.getElementById('modal-tambah-card');
    const btnOpenTambahSlot = document.getElementById('btn-open-tambah-slot');
    const btnsCloseTambahSlot = document.querySelectorAll('.btn-close-tambah-slot');
    const formTambahSlot = document.getElementById('form-tambah-slot');

    const modalEditSlot = document.getElementById('modal-edit-slot');
    const modalEditCard = document.getElementById('modal-edit-card');
    const btnsCloseEditSlot = document.querySelectorAll('.btn-close-edit-slot');
    const formEditSlot = document.getElementById('form-edit-slot');

    // Buka Modal Tambah Slot
    function openModalTambahSlot() {
        if (!modalTambahSlot) return;
        modalTambahSlot.classList.remove('hidden');
        setTimeout(() => {
            modalTambahSlot.classList.remove('opacity-0');
            modalTambahSlot.classList.add('opacity-100');
            if (modalTambahCard) {
                modalTambahCard.classList.remove('scale-95');
                modalTambahCard.classList.add('scale-100');
            }
        }, 10);
    }

    function closeModalTambahSlot() {
        if (!modalTambahSlot) return;
        modalTambahSlot.classList.remove('opacity-100');
        modalTambahSlot.classList.add('opacity-0');
        if (modalTambahCard) {
            modalTambahCard.classList.remove('scale-100');
            modalTambahCard.classList.add('scale-95');
        }
        setTimeout(() => {
            modalTambahSlot.classList.add('hidden');
        }, 200);
    }

    if (btnOpenTambahSlot) btnOpenTambahSlot.addEventListener('click', openModalTambahSlot);
    btnsCloseTambahSlot.forEach(btn => btn.addEventListener('click', closeModalTambahSlot));

    if (modalTambahSlot) {
        modalTambahSlot.addEventListener('click', (e) => {
            if (e.target === modalTambahSlot) closeModalTambahSlot();
        });
    }

    // Kirim form apa pun dan tampilkan hasilnya lewat PMMAlert.
    async function kirimForm(form, pesanSukses, judulSukses, onSukses) {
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
                notify.error(errorPertama || data.message || 'Data slot gagal disimpan.', {
                    title: 'Gagal Menyimpan',
                });

                return false;
            }

            notify.success(data.message || pesanSukses, { title: judulSukses });
            if (onSukses) onSukses();

            return true;
        } catch (err) {
            console.error('Error mengirim form slot:', err);
            notify.error('Gagal terhubung ke server. Silakan coba lagi.', {
                title: 'Koneksi Bermasalah',
            });

            return false;
        }
    }

    // Submit Form Tambah Slot
    if (formTambahSlot) {
        formTambahSlot.addEventListener('submit', async function (e) {
            e.preventDefault();

            const berhasil = await kirimForm(
                formTambahSlot,
                'Slot jadwal baru berhasil dibuat dan dibuka.',
                'Slot Tersimpan',
                () => {
                    closeModalTambahSlot();
                    reloadAfter();
                }
            );

            if (berhasil) {
                formTambahSlot.reset();
            }
        });
    }

    // Buka Modal Edit Slot
    function openModalEditSlot(data) {
        if (!modalEditSlot) return;

        const { jam, tanggal, kuota, terisi, status, url } = data;

        const infoJamEl = document.getElementById('modal-edit-info-jam');
        const infoTanggalEl = document.getElementById('modal-edit-info-tanggal');
        const inputKuota = document.getElementById('edit-kuota');
        const infoTerisi = document.getElementById('edit-terisi-info');
        const selectStatus = document.getElementById('edit-status');

        if (infoJamEl) infoJamEl.textContent = jam || '08:00 - 10:00';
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
            const data = {
                jam: this.dataset.jam || '08:00 - 10:00',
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

    // Submit Form Edit Slot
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

    // Toggle Fast Status Buka/Tutup Slot
    document.querySelectorAll('.btn-toggle-slot').forEach(btn => {
        btn.addEventListener('click', async function () {
            const currentStatus = this.dataset.status;
            const nextStatus = (currentStatus === 'dibuka' || currentStatus === 'penuh') ? 'ditutup' : 'dibuka';
            const akanDitutup = nextStatus === 'ditutup';
            const pesan = akanDitutup
                ? 'Menutup slot ini akan menghentikan penerimaan booking baru. Data booking yang sudah terdaftar tetap aman.'
                : 'Membuka kembali slot ini akan menampilkan kembali kuota servis kepada pelanggan.';

            const disetujui = await notify.confirm(pesan, {
                title: akanDitutup ? 'Tutup Slot Jadwal?' : 'Buka Kembali Slot Jadwal?',
                confirmText: akanDitutup ? 'Ya, Tutup Slot' : 'Ya, Buka Slot',
                cancelText: 'Batal',
                danger: akanDitutup,
            });

            if (!disetujui) {
                return;
            }

            // Kirim ke server; tombol membawa data-url slot terkait.
            const tujuan = this.dataset.url;

            if (!tujuan) {
                notify.error('Tautan aksi slot tidak ditemukan. Muat ulang halaman.', {
                    title: 'Gagal',
                });

                return;
            }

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
                    notify.error(data.message || 'Status slot gagal diperbarui.', {
                        title: 'Gagal',
                    });

                    return;
                }

                notify.success(
                    data.message || `Status slot berhasil diperbarui menjadi ${nextStatus.toUpperCase()}.`,
                    { title: 'Status Diperbarui' }
                );
                reloadAfter();
            } catch (err) {
                console.error('Error toggle slot:', err);
                notify.error('Gagal terhubung ke server. Silakan coba lagi.', {
                    title: 'Koneksi Bermasalah',
                });
            }
        });
    });

    // Global Keydown ESC untuk menutup semua modal yang aktif
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (modalPesanan && !modalPesanan.classList.contains('hidden')) closeModalPesanan();
            if (modalTambahSlot && !modalTambahSlot.classList.contains('hidden')) closeModalTambahSlot();
            if (modalEditSlot && !modalEditSlot.classList.contains('hidden')) closeModalEditSlot();
        }
    });

    // ============================================================
    // 3. SUBMIT HANDLER FORM TERIMA & TOLAK PESANAN
    // ============================================================
    [formTerima, formTolak].forEach(form => {
        if (!form) return;

        form.addEventListener('submit', function (e) {
            e.preventDefault();

            const isTerima = form.id === 'form-terima-modal';
            const formData = new FormData(form);

            if (isTerima) {
                const idMekanik = formData.get('id_mekanik');
                if (!idMekanik) {
                    notify.warning('Harap pilih mekanik bertugas terlebih dahulu.', {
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
            .then(res => res.json().catch(() => ({ status: 'success' })))
            .then(data => {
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
                notify.error('Gagal mengirim respons ke server. Silakan coba lagi.', {
                    title: 'Koneksi Bermasalah',
                });
                closeModalPesanan();
            });
        });
    });

    // ============================================================
    // 6. TANDAI PESANAN SELESAI (halaman daftar & detail pesanan)
    // ============================================================
    document.querySelectorAll('.btn-selesai-pesanan').forEach(btn => {
        btn.addEventListener('click', async function () {
            const tujuan = this.dataset.url;
            const kode = this.dataset.kode || 'pesanan ini';

            if (!tujuan) {
                notify.error('Tautan aksi tidak ditemukan. Muat ulang halaman.', { title: 'Gagal' });

                return;
            }

            const disetujui = await notify.confirm(
                `Tandai ${kode} sebagai selesai? Notifikasi akan dikirim ke aplikasi mobile pelanggan.`,
                {
                    title: 'Selesaikan Pesanan?',
                    confirmText: 'Ya, Selesaikan',
                    cancelText: 'Batal',
                }
            );

            if (!disetujui) {
                return;
            }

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
                    notify.error(data.message || 'Pesanan gagal diselesaikan.', { title: 'Gagal' });

                    return;
                }

                notify.success(data.message || 'Pesanan ditandai selesai.', { title: 'Pesanan Selesai' });
                reloadAfter();
            } catch (err) {
                console.error('Error menyelesaikan pesanan:', err);
                notify.error('Gagal terhubung ke server. Silakan coba lagi.', {
                    title: 'Koneksi Bermasalah',
                });
            }
        });
    });

    // ============================================================
    // 5. CRUD MASTER DATA MEKANIK
    // ============================================================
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

    // --- Modal Tambah ---
    document.querySelectorAll('.btn-open-tambah-mekanik, #btn-open-tambah-mekanik').forEach(btn => {
        btn.addEventListener('click', () => {
            if (formTambahMekanik) formTambahMekanik.reset();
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
        const elSpesialis = document.getElementById('edit-spesialis');
        const elNoHp = document.getElementById('edit-no-hp-mekanik');
        const elAktif = document.getElementById('edit-aktif');

        if (elNama) elNama.value = data.nama || '';
        if (elSpesialis) elSpesialis.value = data.spesialis || '';
        if (elNoHp) elNoHp.value = data.noHp || '';
        if (elAktif) elAktif.checked = data.aktif === '1';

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
                spesialis: this.dataset.spesialis,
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

    // ESC menutup modal mekanik juga
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;

        if (modalTambahMekanik && !modalTambahMekanik.classList.contains('hidden')) {
            tutupModal(modalTambahMekanik, modalTambahMekanikCard);
        }
        if (modalEditMekanik && !modalEditMekanik.classList.contains('hidden')) {
            tutupModal(modalEditMekanik, modalEditMekanikCard);
        }
    });

    // ============================================================
    // 4. CAROUSEL INFORMASI FITUR LOGIN
    // ============================================================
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

});
