const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const read = path => fs.readFileSync(`${__dirname}/../../${path}`, 'utf8');
const layout = read('resources/views/layouts/app.blade.php');
const themes = ['windows11', 'macos', 'fluent', 'macos-minimal', 'bento'];

test('Each theme covers the sidebar menu, without external SVG dependencies', () => {
    const items = new Set(['layout-dashboard', 'life-buoy', 'id-card', 'contact-round']);
    const menu = layout.slice(layout.indexOf('$groups = [];'), layout.indexOf('</nav>'));
    for (const match of menu.matchAll(/\],\s*'([a-z0-9-]+)',\s*'|\$groups\['\w+'\] = \[.*?, '([a-z0-9-]+)',|data-menu-icon="([a-z0-9-]+)"/g)) {
        items.add(match[1] || match[2] || match[3]);
    }
    assert.ok(items.size > 60);
    for (const theme of themes) {
        const sprite = read(`public/images/sidebar/${theme}.svg`);
        const ids = [...sprite.matchAll(/ id="([^"]+)"/g)].map(m => m[1]);
        assert.equal(new Set(ids).size, ids.length);
        for (const key of items) assert.ok(ids.includes(key), `${theme}: ${key}`);
        assert.doesNotMatch(sprite, /<script|<foreignObject|href="(?!#)| on\w+=/i);
        assert.match(sprite, /MIT License|CC BY 4.0/);
    }
    assert.match(layout, /sims-theme-changed/);
});

test('Main and mini icons stay at 30px, expanded submenus at 20px', () => {
    function dimensions(selector) {
        const rule = layout.split(selector + ' {')[1]?.split('}')[0];
        assert.ok(rule, selector);
        return ['width', 'height'].map(key => rule.match(new RegExp(`\\b${key}:\\s*(\\d+)px`))?.[1]);
    }
    assert.deepEqual(dimensions('.sidebar nav .menu-glyph'), ['30', '30']);
    assert.deepEqual(dimensions('.sidebar:not(.is-mini) nav .nav-sublink .menu-glyph'), ['20', '20']);
});

test('Profile credits all five icon sources', () => {
    const profile = read('resources/views/profile/index.blade.php');
    assert.match(profile, /Lisensi Pihak Ketiga/);
    const notices = read('resources/views/profile/icon-licenses.blade.php');
    for (const owner of ['Microsoft Corporation','Phosphor Icons','480 Design','Paweł Kuna','Gerrit Halfmann']) assert.ok(notices.includes(owner));
    assert.match(notices, /creativecommons.org\/licenses\/by\/4.0/);
});
