import { Chart } from 'chart.js/auto';

/**
 * Grafik harian dashboard. Datanya sudah dihitung DashboardController dan dibaca
 * dari blok JSON di halaman, jadi tidak ada request tambahan. Grafik baru dibuat
 * saat panel masuk viewport dan menghormati prefers-reduced-motion.
 */
const wilayah = document.getElementById('grafik-harian');
const sumber = document.getElementById('data-grafik-harian');

if (wilayah && sumber) {
    let angka = null;

    try {
        angka = JSON.parse(sumber.textContent || 'null');
    } catch (salah) {
        console.error('Data grafik tidak terbaca:', salah);
    }

    const grafik = {};
    let sudahDibangun = false;

    function gagalMuat() {
        wilayah.querySelectorAll('[data-skeleton]').forEach((el) => el.remove());
        wilayah.querySelectorAll('[data-grafik-error]').forEach((el) => {
            el.hidden = false;
        });
        wilayah.querySelectorAll('[data-grafik-kontrol]').forEach((el) => {
            el.hidden = true;
        });
    }

    function pasangKontrolSeri() {
        wilayah.querySelectorAll('[data-seri]').forEach((tombol) => {
            tombol.addEventListener('click', () => {
                const target = grafik[tombol.dataset.grafik];

                if (!target) {
                    return;
                }

                const indeks = Number(tombol.dataset.seri);
                const sedangTerlihat = target.isDatasetVisible(indeks);

                target.setDatasetVisibility(indeks, !sedangTerlihat);
                tombol.setAttribute('aria-pressed', String(!sedangTerlihat));
                tombol.classList.toggle('opacity-50', sedangTerlihat);
                target.update('none');
            });
        });
    }

    function bangun() {
        if (sudahDibangun) {
            return;
        }

        sudahDibangun = true;

        const kanvasAktivitas = document.getElementById('grafik-aktivitas');
        const kanvasBiaya = document.getElementById('grafik-biaya');

        if (!angka || !Array.isArray(angka.label) || !kanvasAktivitas || !kanvasBiaya) {
            gagalMuat();

            return;
        }

        const gerak = window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? false
            : { duration: 200 };
        const grid = { color: 'rgba(148, 163, 184, 0.25)' };
        const sumbuX = { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, font: { size: 10 } } };
        const ringkas = (nilai) => new Intl.NumberFormat('id-ID', {
            notation: 'compact',
            maximumFractionDigits: 1,
        }).format(nilai);

        try {
            grafik.aktivitas = new Chart(kanvasAktivitas, {
                type: 'line',
                data: {
                    labels: angka.label,
                    datasets: [
                        {
                            label: 'Pesanan masuk',
                            data: angka.masuk,
                            borderColor: '#1F3864',
                            backgroundColor: 'rgba(31, 56, 100, 0.12)',
                            borderWidth: 2,
                            tension: 0.25,
                            pointRadius: 2,
                            pointStyle: 'circle',
                            fill: true,
                        },
                        {
                            label: 'Kendaraan selesai',
                            data: angka.selesai,
                            borderColor: '#059669',
                            borderWidth: 2,
                            borderDash: [6, 4],
                            tension: 0.25,
                            pointRadius: 2,
                            pointStyle: 'rectRot',
                            fill: false,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: gerak,
                    interaction: { mode: 'index', intersect: false },
                    plugins: { legend: { display: false } },
                    scales: {
                        x: sumbuX,
                        y: {
                            beginAtZero: true,
                            grid,
                            ticks: { precision: 0, font: { size: 10 } },
                        },
                    },
                },
            });

            grafik.biaya = new Chart(kanvasBiaya, {
                type: 'bar',
                data: {
                    labels: angka.label,
                    datasets: [
                        { label: 'Jasa', data: angka.jasa, backgroundColor: '#1F3864', stack: 'biaya' },
                        { label: 'Sparepart', data: angka.sparepart, backgroundColor: '#E5A919', stack: 'biaya' },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: gerak,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (item) => `${item.dataset.label}: Rp ${ringkas(item.parsed.y)}`,
                            },
                        },
                    },
                    scales: {
                        x: { ...sumbuX, stacked: true },
                        y: {
                            stacked: true,
                            beginAtZero: true,
                            grid,
                            ticks: {
                                font: { size: 10 },
                                callback: (nilai) => `Rp ${ringkas(nilai)}`,
                            },
                        },
                    },
                },
            });

            pasangKontrolSeri();
            wilayah.querySelectorAll('[data-skeleton]').forEach((el) => el.remove());
        } catch (salah) {
            console.error('Grafik dashboard gagal dibuat:', salah);
            gagalMuat();
        }
    }

    if ('IntersectionObserver' in window) {
        const pengamat = new IntersectionObserver((entri) => {
            if (entri.some((item) => item.isIntersecting)) {
                bangun();
                pengamat.disconnect();
            }
        }, { rootMargin: '160px 0px' });

        pengamat.observe(wilayah);
    } else {
        bangun();
    }
}
