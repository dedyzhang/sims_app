const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const kerjakan = fs.readFileSync('resources/views/ujian/siswa/kerjakan.blade.php', 'utf8');
const terkunci = fs.readFileSync('resources/views/ujian/siswa/terkunci.blade.php', 'utf8');
const potong = (teks, awal, akhir) => teks.slice(teks.indexOf(awal), teks.indexOf(akhir, teks.indexOf(awal)));

function halamanSoal() {
    let kini = 100000; const terkirim = []; const urutan = [];
    const metode = potong(kerjakan, '        flushPendingAnswersBeacon() {', '        laporKeluar(tipe) {');
    const ctx = vm.createContext({
        Date: { now: () => kini }, cfg: { urlSinkronBatch: '/sinkron', perangkatToken: 't' },
        fetch: (url, opsi) => { terkirim.push(opsi.body); urutan.push('kirim'); return Promise.resolve(); },
    });
    const hal = vm.runInContext(`({ ${metode} })`, ctx);
    Object.assign(hal, { terkunci: false, _sinkronDitutup: false, _syncJedaSampai: 0, _dirtyQueue: { a: { id_soal: 'a', dijawab_ms: 1 } }, payloadKirim: x => x });
    return { hal, ctx, terkirim, urutan, maju: n => kini += n };
}

test('meninggalkan halaman hanya mengirim jawaban tertunda satu kali', () => {
    const { hal, terkirim } = halamanSoal();
    hal.flushPendingAnswersBeacon(); hal.flushPendingAnswersBeacon(); hal.flushPendingAnswersBeacon();
    assert.equal(terkirim.length, 1);
});

test('jawaban baru atau percobaan berikutnya tetap dikirim', () => {
    const { hal, terkirim, maju } = halamanSoal();
    hal.flushPendingAnswersBeacon();
    hal._dirtyQueue.b = { id_soal: 'b', dijawab_ms: 2 };
    hal.flushPendingAnswersBeacon();
    assert.equal(terkirim.length, 2);
    maju(2000); hal.flushPendingAnswersBeacon();
    assert.equal(terkirim.length, 3);
});

test('halaman terkunci tidak mengirim dan tidak membuang jawaban', () => {
    const { hal, terkirim } = halamanSoal();
    hal.terkunci = true;
    hal.flushPendingAnswersBeacon();
    assert.equal(terkirim.length, 0);
    assert.deepEqual(Object.keys(hal._dirtyQueue), ['a']);
});

test('ganti tab mengirim jawaban sebelum mengunci', () => {
    const { hal, ctx, urutan } = halamanSoal();
    let sembunyi;
    ctx.document = { hidden: true, addEventListener: (_, fn) => sembunyi = fn };
    Object.assign(hal, { intentional: false, fsActive: true, laporKeluar() { urutan.push('kunci'); this.terkunci = true; } });
    ctx.hal = hal;
    const pasang = potong(kerjakan, "            document.addEventListener('visibilitychange', () => {\n", "            window.addEventListener('beforeunload'");
    vm.runInContext(`(function () { ${pasang} }).call(hal)`, ctx);
    sembunyi();
    assert.deepEqual(urutan, ['kirim', 'kunci']);
});

async function halamanTerkunci(respons) {
    const jadwal = []; const diminta = []; const lokasi = { pindah: 0, get href() { return '/kerjakan'; }, set href(_) { this.pindah++; } };
    const skrip = potong(terkunci, '    function cekBukaKunci() {', "    document.addEventListener('click'").replace(/\{\{[\s\S]*?\}\}/, "'/status'");
    vm.runInNewContext(skrip, {
        document: { hidden: false }, window: { location: lokasi }, Math, setTimeout: fn => jadwal.push(fn),
        fetch: url => { diminta.push(url); return Promise.resolve(respons); },
    });
    jadwal[0]();
    await new Promise(setImmediate);
    return { pindah: lokasi.pindah, jadwal: jadwal.length, diminta };
}
const json = d => ({ ok: true, json: () => Promise.resolve(d) });

test('halaman terkunci bertanya ke endpoint status dan tetap menunggu selama terkunci', async () => {
    for (const r of [json({ perangkat_aktif: false, dikunci: true, kunci_terbuka: false }), json({ perangkat_aktif: true, dikunci: true }), json({ perangkat_aktif: false, dikunci: true }), { ok: false }]) {
        const h = await halamanTerkunci(r);
        assert.deepEqual(h.diminta, ['/status']); assert.equal(h.pindah, 0); assert.equal(h.jadwal, 2);
    }
});

test('halaman terkunci dimuat sekali setelah pengawas membuka kunci', async () => {
    for (const d of [{ perangkat_aktif: false, dikunci: true, kunci_terbuka: true }, { perangkat_aktif: true, dikunci: false }]) {
        const h = await halamanTerkunci(json(d));
        assert.equal(h.pindah, 1); assert.equal(h.jadwal, 1);
    }
});
