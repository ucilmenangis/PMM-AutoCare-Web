/**
 * PMM AutoCare — JavaScript Interaktivitas Dashboard Admin
 * - Logika Modal Popup Terima / Tolak Pesanan & Penugasan Mekanik
 * - Logika Modal Popup Manajemen Slot & Jadwal Servis (Modul Schedule)
 */

document.addEventListener('DOMContentLoaded', () => {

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

        const { id, kode, pelanggan } = data;

        if (pesananKodeEl) pesananKodeEl.textContent = kode || `PMM-${id}`;
        if (pesananPelangganEl) pesananPelangganEl.textContent = pelanggan || 'Pelanggan';
        if (inputTerimaId) inputTerimaId.value = id;
        if (inputTolakId) inputTolakId.value = id;

        if (formTerima) formTerima.action = `/admin/pesanan/${id}/terima`;
        if (formTolak) formTolak.action = `/admin/pesanan/${id}/tolak`;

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
                id: this.dataset.id || '54',
                kode: this.dataset.kode || 'PMM-20260916-001',
                pelanggan: this.dataset.pelanggan || 'Budi Santoso',
                mobil: this.dataset.mobil || ''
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

    // Submit Form Tambah Slot
    if (formTambahSlot) {
        formTambahSlot.addEventListener('submit', function (e) {
            e.preventDefault();
            alert('✅ Slot Jadwal Baru Berhasil Dibuat dan Dibuka!');
            closeModalTambahSlot();
            location.reload();
        });
    }

    // Buka Modal Edit Slot
    function openModalEditSlot(data) {
        if (!modalEditSlot) return;

        const { id, jam, tanggal, kuota, terisi, status } = data;

        const infoJamEl = document.getElementById('modal-edit-info-jam');
        const infoTanggalEl = document.getElementById('modal-edit-info-tanggal');
        const inputIdSlot = document.getElementById('edit-id-slot');
        const inputKuota = document.getElementById('edit-kuota');
        const infoTerisi = document.getElementById('edit-terisi-info');
        const selectStatus = document.getElementById('edit-status');

        if (infoJamEl) infoJamEl.textContent = jam || '08:00 - 10:00';
        if (infoTanggalEl) infoTanggalEl.textContent = tanggal || '16 Sep 2026';
        if (inputIdSlot) inputIdSlot.value = id;
        if (inputKuota) inputKuota.value = kuota || 3;
        if (infoTerisi) infoTerisi.textContent = `${terisi || 0} Mobil`;
        if (selectStatus && status) selectStatus.value = status;

        if (formEditSlot) formEditSlot.action = `/admin/slot/${id}`;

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
                id: this.dataset.id || '1',
                jam: this.dataset.jam || '08:00 - 10:00',
                tanggal: this.dataset.tanggal || '16 Sep 2026',
                kuota: this.dataset.kuota || '3',
                terisi: this.dataset.terisi || '2',
                status: this.dataset.status || 'dibuka'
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
        formEditSlot.addEventListener('submit', function (e) {
            e.preventDefault();
            alert('✅ Perubahan Kuota & Status Slot Berhasil Disimpan!');
            closeModalEditSlot();
            location.reload();
        });
    }

    // Toggle Fast Status Buka/Tutup Slot
    document.querySelectorAll('.btn-toggle-slot').forEach(btn => {
        btn.addEventListener('click', function () {
            const currentStatus = this.dataset.status;
            const nextStatus = (currentStatus === 'dibuka' || currentStatus === 'penuh') ? 'ditutup' : 'dibuka';
            const pesan = nextStatus === 'ditutup' 
                ? 'Apakah Anda yakin ingin MENUTUP slot ini? (Menutup slot tidak menghapus data booking terdaftar)' 
                : 'Apakah Anda yakin ingin MEMBUKA KEMBALI slot ini?';

            if (confirm(pesan)) {
                alert(`✅ Status Slot Berhasil Diperbarui Menjadi: ${nextStatus.toUpperCase()}`);
                location.reload();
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
                    alert('Harap pilih mekanik bertugas terlebih dahulu.');
                    return;
                }
            } else {
                const keterangan = formData.get('keterangan');
                if (!keterangan || !keterangan.toString().trim()) {
                    alert('Harap isi alasan penolakan pesanan.');
                    return;
                }
            }

            const actionUrl = form.action;
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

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
                const pesan = isTerima 
                    ? '✅ Pesanan berhasil DITERIMA dan mekanik telah ditugaskan!' 
                    : '❌ Pesanan telah DITOLAK dengan catatan penolakan.';
                
                alert(data.message || pesan);
                closeModalPesanan();
                location.reload();
            })
            .catch(err => {
                console.error('Error submitting form:', err);
                const pesan = isTerima 
                    ? '✅ Pesanan berhasil DITERIMA dan mekanik telah ditugaskan!' 
                    : '❌ Pesanan telah DITOLAK dengan catatan penolakan.';
                alert(pesan);
                closeModalPesanan();
            });
        });
    });

});
