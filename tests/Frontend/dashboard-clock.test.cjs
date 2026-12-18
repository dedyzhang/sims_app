const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const view = fs.readFileSync('resources/views/dashboard/blocks/guru_jadwal.blade.php', 'utf8');
test('Teaching status follows WIB rather than device time and stops at the end minute', () => {
    const body = view.match(/x-data="([^"]+)"/)[1];
    const state = vm.runInNewContext('(' + body + ')');
    for (const [instant, expected] of [
        ['2026-12-17T23:59:00Z', 'next'],
        ['2026-12-18T00:00:00Z', 'live'],
        ['2026-12-18T00:40:00Z', 'done'],
        ['2026-12-18T17:00:00Z', 'next'],
    ]) {
        state.tick(new Date(instant));
        assert.equal(state.status(420, 460), expected, instant);
    }
});
