import Chart from 'chart.js/auto';

const data = JSON.parse(document.getElementById('data-grafik-laporan').textContent);
const harian = data.harian;
const mingguan = harian.length > 62;
const kelompok = [];
for (let i = 0; i < harian.length; i += mingguan ? 7 : 1) {
    const hari = harian.slice(i, i + (mingguan ? 7 : 1));
    const jumlah = (kolom) => hari.reduce((total, baris) => total + baris[kolom], 0);
    kelompok.push({
        label: hari.length > 1 ? `${hari[0].tanggal} – ${hari[hari.length - 1].tanggal}` : hari[0].tanggal,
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
tampilkan('keuangan', labels, pendapatan, { scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } } });
tampilkan('pesanan', labels, [seri('Pesanan masuk', 'pesanan', '#1F3864'), seri('Mobil selesai', 'selesai', '#8BA2D5')], { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } });
tampilkan('sparepart', data.sparepart.map((item) => item.nama), [{ label: 'Jumlah', data: data.sparepart.map((item) => item.jumlah), backgroundColor: '#1F3864' }], { indexAxis: 'y', scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } });
