const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const html = readFileSync(path.join(__dirname, '../../resources/sarpras/denah-editor.html'), 'utf8');
const script = html.match(/<script>([\s\S]*?)<\/script>/)[1];

async function openEditor({ x = 98.25, y = 97, w = 14.02, h = 9.13 } = {}) {
    const room = {
        id: 'room-id', kode: 'R-UJI', nama: 'Ruang Uji', x, y, w, h, warna: '#172554',
        simpan: '/sarpras/ruangan/room-id/posisi', status: 'dijadwalkan', label: 'Dijadwalkan',
        slots: [{ jam: '09:00 – 10:00', label: 'Dijadwalkan' }],
    };
    const tanggal = '2026-12-21';
    const elements = Object.fromEntries([...html.matchAll(/\bid="([^"\s]+)"/g)].map(([, id]) => [id, element()]));
    function element() {
        return {
            children: [], style: {}, value: '', events: {},
            appendChild(node) { this.children.push(node); },
            append(...nodes) { this.children.push(...nodes); },
            replaceChildren(...nodes) { this.children = nodes; },
            setAttribute() {}, setPointerCapture() {},
            getBoundingClientRect: () => ({ left: 0, top: 0, width: 1000, height: 640 }),
            addEventListener(name, handler) { this.events[name] = handler; },
        };
    }
    const writes = [], reads = [], prompts = [];
    let accept = true;
    vm.runInNewContext(script, {
        URL, URLSearchParams, location: new URL(`http://sims.test/sarpras/denah-kelola/editor?denah=00000000-0000-0000-0000-000000000000&tanggal=${tanggal}`),
        document: { getElementById: id => elements[id], createElement: element, createElementNS: element },
        window: { addEventListener() {} },
        Option: function(text, value) { Object.assign(this, { text, value }); },
        confirm: message => { prompts.push(message); return accept; },
        async fetch(url, options) {
            if (options.method === 'POST') {
                const body = JSON.parse(options.body);
                writes.push(body);
                Object.assign(room, {
                    x: body.pos_x ?? room.x, y: body.pos_y ?? room.y, w: body.lebar ?? room.w, h: body.tinggi ?? room.h, warna: body.warna,
                });
                return { ok: true, json: async () => ({ ok: true, pos_x: room.x, pos_y: room.y, lebar: room.w, tinggi: room.h, warna: room.warna }) };
            }
            reads.push(url.searchParams.get('tanggal'));
            return { ok: true, json: async () => ({ nama: 'Lantai 1', tanggal, ruangan: [{ ...room }], kembali: `/sarpras/denah/lantai-1?tanggal=${tanggal}` }) };
        },
    });
    await new Promise(resolve => setImmediate(resolve)); // Allow initial editor-data request to finish.
    const change = (id, value) => { elements[id].value = value; elements[id].onchange(); };
    const select = () => change('blocks', '0');
    select();
    return { elements, change, select, writes, reads, prompts, room, confirmWith: decision => { accept = decision; }, save: () => elements['save-room'].onclick() };
}

test('ubah warna ruangan di tepi kanvas tanpa memindah atau mengubah ukurannya', async () => {
    const editor = await openEditor();
    editor.change('block-color', '#abcdef');
    await editor.save();
    assert.deepEqual(editor.writes, [{ warna: '#abcdef' }]);
    assert.match(editor.prompts[0], /warna saja/i);
    assert.match(editor.elements['floor-info'].textContent, /1 ruangan.*di luar batas/i);
    assert.match(editor.elements['room-slots'].children[0].textContent, /09:00 – 10:00/);
    assert.deepEqual(editor.reads, ['2026-12-21']);
    await editor.save();
    assert.equal(editor.writes.length, 1, 'Simpan ulang tanpa perubahan tidak mengirim POST');
});

test('koreksi posisi baru tersimpan setelah dipilih dan dikonfirmasi', async () => {
    const editor = await openEditor();
    const correction = editor.elements['use-canvas-geometry'];
    assert.equal(correction.hidden, false);
    await editor.save();
    assert.equal(editor.writes.length, 0);
    correction.onclick();
    assert.match(editor.elements['geometry-info'].textContent, /akan dipakai saat disimpan/);
    editor.confirmWith(false);
    await editor.save();
    assert.equal(editor.writes.length, 0);
    editor.confirmWith(true);
    await editor.save();
    assert.equal(editor.writes[0].pos_x, 95.6);
    assert.equal(editor.writes[0].lebar, 8.8);
    assert.equal(correction.hidden, true);
    assert.doesNotMatch(editor.elements['floor-info'].textContent, /di luar batas/);

    // Simulate another editor moving the room, then refresh using the existing schedule request.
    editor.room.x = 70;
    const y = editor.room.y;
    await editor.elements['booking-refresh'].onclick();
    editor.change('block-color', '#abcdef');
    await editor.save();
    assert.deepEqual(editor.writes[1], { warna: '#abcdef' });
});

test('geser blok dengan pointer dan ubah ukuran lewat bidang angka', async () => {
    const editor = await openEditor({ x: 50, y: 50 });
    const { events } = editor.elements.map;
    const pointer = { pointerId: 1, button: 0, clientX: 500, clientY: 350, target: { dataset: { index: '0' } } };
    events.pointerdown(pointer);
    events.pointermove({ ...pointer, clientX: 510 });
    events.pointerup(pointer);
    editor.change('w', '150');
    await editor.save();
    assert.equal(editor.writes[0].pos_x, 51.5);
    assert.equal(editor.writes[0].lebar, 15);
});

test('membatalkan koreksi lewat Urungkan tetap menyimpan warna saja', async () => {
    const editor = await openEditor();
    editor.change('block-color', '#abcdef');
    editor.elements['use-canvas-geometry'].onclick();
    editor.elements.undo.onclick();
    editor.select();
    await editor.save();
    assert.deepEqual(editor.writes, [{ warna: '#abcdef' }]);
});
