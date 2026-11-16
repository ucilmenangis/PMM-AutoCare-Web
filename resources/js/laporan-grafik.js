import Chart from 'chart.js/auto';

const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

export function labelTanggal(tanggal, tahun = false) {
    const [y, m, d] = tanggal.split('-').map(Number);
    return `${d} ${bulan[m - 1]}${tahun ? ` ${y}` : ''}`;
}

export function labelRentang(mulai, selesai) {
    const [tahunMulai, bulanMulai, hariMulai] = mulai.split('-').map(Number);
    const [tahunAkhir, bulanAkhir] = selesai.split('-').map(Number);
    if (tahunMulai !== tahunAkhir) return `${labelTanggal(mulai, true)}–${labelTanggal(selesai, true)}`;
    if (bulanMulai !== bulanAkhir) return `${labelTanggal(mulai)}–${labelTanggal(selesai)}`;
    return `${hariMulai}–${labelTanggal(selesai)}`;
}

export function rupiah(angka) {
    return `Rp ${new Intl.NumberFormat('id-ID').format(angka)}`;
}

export function rupiahSumbu(angka) {
    const nilai = Math.abs(angka);
    if (nilai >= 1000000000) return `${rupiah(angka / 1000000000)} miliar`;
    if (nilai >= 1000000) return `${rupiah(angka / 1000000)} jt`;
    if (nilai >= 1000) return `${rupiah(angka / 1000)} rb`;
    return rupiah(angka);
}

const sumbuTanggal = { ticks: { minRotation: 0, maxRotation: 0, autoSkip: true, maxTicksLimit: 8 } };


const data = JSON.parse(document.getElementById('data-grafik-laporan').textContent);
const harian = data.harian;
const mingguan = harian.length > 62;
const kelompok = [];
for (let i = 0; i < harian.length; i += mingguan ? 7 : 1) {
    const hari = harian.slice(i, i + (mingguan ? 7 : 1));
    const jumlah = (kolom) => hari.reduce((total, baris) => total + baris[kolom], 0);
    kelompok.push({
        label: hari.length > 1 ? labelRentang(hari[0].tanggal, hari[hari.length - 1].tanggal) : labelTanggal(hari[0].tanggal),
        jasa: jumlah('jasa'), sparepart: jumlah('sparepart'), lainnya: jumlah('lainnya'),
        pesanan: jumlah('pesanan'), selesai: jumlah('selesai'),
    });
}

function tampilkan(id, labels, datasets, pilihan = {}) {
    const canvas = document.getElementById(`grafik-${id}`);
    if (!canvas) return;
    new Chart(canvas, {
        type: 'bar',
        data: { labels, datasets },
        options: { responsive: true, maintainAspectRatio: false, ...pilihan },
    });
}

const labels = kelompok.map((hari) => hari.label);
const seri = (label, kolom, warna) => ({ label, data: kelompok.map((hari) => hari[kolom]), backgroundColor: warna });
const pendapatan = [seri('Jasa', 'jasa', '#1F3864'), seri('Sparepart', 'sparepart', '#8BA2D5')];
if (kelompok.some((hari) => hari.lainnya !== 0)) pendapatan.push(seri('Biaya lainnya', 'lainnya', '#E5A919'));
tampilkan('keuangan', labels, pendapatan, {
    interaction: { mode: 'index', intersect: false },
    plugins: { tooltip: { callbacks: {
        label: (konteks) => `${konteks.dataset.label}: ${rupiah(konteks.parsed.y)}`,
        footer: (baris) => `Total: ${rupiah(baris.reduce((total, item) => total + item.parsed.y, 0))}`,
    } } },
    scales: { x: { ...sumbuTanggal, stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { callback: rupiahSumbu } } },
});
tampilkan('pesanan', labels, [seri('Pesanan masuk', 'pesanan', '#1F3864'), seri('Mobil selesai', 'selesai', '#8BA2D5')], { scales: { x: sumbuTanggal, y: { beginAtZero: true, ticks: { precision: 0 } } } });
tampilkan('sparepart', data.sparepart.map((item) => item.nama), [{ label: 'Jumlah', data: data.sparepart.map((item) => item.jumlah), backgroundColor: '#1F3864' }], { indexAxis: 'y', scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } });
