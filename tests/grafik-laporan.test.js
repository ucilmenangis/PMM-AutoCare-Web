import { test } from 'node:test';
import assert from 'node:assert/strict';

globalThis.document = { getElementById: (id) => id === 'data-grafik-laporan' ? { textContent: '{"harian":[],"sparepart":[]}' } : null };
const grafik = await import('../resources/js/laporan-grafik.js');

test('tanggal dan rentang memakai label Indonesia', () => {
    assert.equal(grafik.labelTanggal('2026-11-01'), '1 Nov');
    assert.equal(grafik.labelRentang('2026-11-01', '2026-11-07'), '1–7 Nov');
    assert.equal(grafik.labelRentang('2026-10-29', '2026-11-04'), '29 Okt–4 Nov');
    assert.equal(grafik.labelRentang('2025-12-29', '2026-01-04'), '29 Des 2025–4 Jan 2026');
});

test('rupiah memakai pemisah Indonesia dan sumbu singkat', () => {
    assert.equal(grafik.rupiah(545000), 'Rp 545.000');
    assert.equal(grafik.rupiahSumbu(600000), 'Rp 600 rb');
    assert.equal(grafik.rupiahSumbu(1500000), 'Rp 1,5 jt');
});
