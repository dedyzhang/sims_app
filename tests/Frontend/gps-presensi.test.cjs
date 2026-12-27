const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function setup(gpsBaru = true) {
    const gps = {};
    const ctx = vm.createContext({navigator: {geolocation:gps}, lucide:{createIcons(){}},
        clearTimeout, setTimeout, fetch:async()=>({ok:false})});
    ctx.window = ctx;
    vm.runInContext(fs.readFileSync('public/js/geo-location.js','utf8'), ctx);
    for (const [view,name] of [['qr/absen','qrAbsen'],['presensi_guru/self','izinPulangQr']]) {
        const src = fs.readFileSync(`resources/views/${view}.blade.php`,'utf8');
        const fn = src.slice(src.indexOf('function '+name)).split('\n}')[0]+'\n}';
        vm.runInContext(fn.replace(/\{\{.*?\}\}/g,'test'),ctx);
    }
    const cfg = {lat:1,lng:104,radius:100,gpsBaru,geoWajib:true,aktif:true,
        points:[{lat:1,lng:104,radius:100,label:'Utama'},{lat:1.0027,lng:104,radius:100,label:'B'}]};
    const qr = ctx.qrAbsen(cfg);
    qr.$nextTick = ()=>{};
    return {gps,qr,guru:ctx.izinPulangQr(cfg),geo:ctx.SimsGeo,ctx};
}
const pos = (latitude,accuracy,age=0)=>({coords:{latitude,longitude:104,accuracy},timestamp:Date.now()-age});

test('GPS baru mengabaikan cache lama, memilih posisi presisi dan berhenti', async()=>{
    const {gps,qr} = setup();
    let stopped = false;
    gps.getCurrentPosition = ok=>ok(pos(1.01,500));
    gps.watchPosition = (ok,fail,opts)=>{
        assert.equal(opts.maximumAge,0);
        queueMicrotask(()=>{ok(pos(1.01,5,45000)); ok(pos(1.0001,8));});
        return 7;
    };
    gps.clearWatch = id=>{stopped = id===7;};
    await qr.locate();
    assert.equal(qr.accuracy,8);
    assert.equal(qr.dalamArea,true);
    assert.ok(stopped);
});

test('gagal perbarui tidak meninggalkan marker atau lingkaran lama',async()=>{
    const {gps,qr} = setup();
    const removed = [];
    qr.map = {removeLayer:x=>removed.push(x)};
    Object.assign(qr,{uMarker:'pin',uAccuracy:'circle',lat:1,lng:104,distMeters:0});
    gps.getCurrentPosition = (_,fail)=>fail({code:1});
    await qr.locate();
    assert.equal(removed.length,2);
    assert.equal(qr.uMarker,null);
    assert.equal(qr.dalamArea,false);
    assert.match(qr.status,/ditolak/);
});

test('QR dan izin guru cocok untuk titik tambahan dan bonus, OFF kembali ke titik utama',async()=>{
    for(const enabled of [true,false]) {
        const {gps,qr,guru} = setup(enabled);
        gps.getCurrentPosition = ok=>ok(pos(1.0028,8));
        await qr.locate(); await guru.locate();
        assert.equal(qr.dist,11);
        assert.equal(guru.dist,enabled ? 11 : 311);
        assert.equal(guru.dalamArea,enabled);
        guru.rushBonus = qr.rushBonus = 60;
        gps.getCurrentPosition = ok=>ok(pos(1.0044,8));
        await qr.locate(); await guru.locate();
        assert.equal(qr.dalamArea,true);
        assert.equal(guru.dalamArea,enabled);
        gps.getCurrentPosition = (_,fail)=>fail({code:2});
        await guru.locate();
        assert.equal(guru.dalamArea,false);
    }
});

test('izin pulang mengikuti pergantian jam sibuk tanpa polling',()=>{
    const {guru} = setup();
    guru.rush = {start:'06:30', end:'07:45', meters:60, serverTime:'07:45:50'};
    guru.openedAt = Date.now();
    const fix = {lat:1.0044,lng:104,accuracy:8};
    guru.applyFix(fix);
    assert.equal(guru.dalamArea,true);
    guru.openedAt -= 20000;
    guru.applyFix(fix);
    assert.equal(guru.dalamArea,false);
});

test('tanpa wajib GPS tidak ada pembacaan; toleransi tidak bertambah karena akurasi',async()=>{
    const {qr,guru,gps,geo} = setup();
    let calls=0;
    gps.getCurrentPosition=()=>{calls++;};
    qr.geoWajib=guru.geoWajib=false;
    await qr.locate(); await guru.locate();
    assert.equal(calls,0);
    assert.equal(geo.withinRadius(150,100),true);
    assert.equal(geo.withinRadius(150.01,100),false);
    qr.geoWajib=true;
    qr.applyFix({lat:1.01,lng:104,accuracy:500});
    assert.equal(qr.dalamArea,false);
    assert.match(qr.status,/Lokasi presisi/);
});

test('sampel terbaik saat waktu habis, izin ditolak dan halaman ditinggal',async()=>{
    const {gps,geo,ctx}=setup();
    let stop=0,leave;
    ctx.addEventListener=(_,fn)=>{leave=fn;};
    gps.clearWatch=()=>stop++;
    gps.watchPosition=ok=>{ok(pos(1,90)); ok(pos(1,45)); ok(pos(1,100)); return 2;};
    assert.equal((await geo.readAttendance(true,10)).accuracy,45);
    const pending=geo.readAttendance(true,1000);
    leave();
    await assert.rejects(pending,/belum ditemukan/);
    gps.watchPosition=(ok,fail)=>{ok(pos(1,55)); fail({code:1}); return 2;};
    await assert.rejects(geo.readAttendance(true,1000),/ditolak/);
    assert.equal(stop,3);
});

test('inisialisasi ulang tidak menggandakan permintaan konfigurasi atau interval',()=>{
    const {ctx,qr}=setup();
    let calls=0, polls=0;
    qr.refreshGeoConfig=()=>calls++;
    ctx.simsPollInterval=()=>++polls;
    ctx.addEventListener=()=>{};
    qr.init(); qr.init();
    assert.equal(calls,1);
    assert.equal(polls,1);
});

test('tautan Google Maps memakai koordinat sah tanpa API key',()=>{
    const {geo} = setup();
    const url = 'https://www.google.com/maps/search/?api=1&query=';
    assert.equal(geo.googleMapsUrl('-6.2','106.816666'),url+'-6.2%2C106.816666');
    assert.equal(geo.googleMapsUrl(0,104),url+'0%2C104');
    for (const [lat,lng] of [['',''],[null,null],[undefined,104],['abc',104],[91,104],[1,181],['1&x=2',104],[' ',104]]) {
        assert.equal(geo.googleMapsUrl(lat,lng),null);
    }
});

test('jam HP lebih cepat 5 menit tidak membuang posisi GPS yang benar',async()=>{
    const {gps,geo} = setup();
    const skew = 300000;
    gps.clearWatch = ()=>{};
    // Sensor terus berdetak: sampel kedua terbukti baru walau jam HP keliru.
    gps.watchPosition = ok=>{
        ok(pos(1,12,skew));
        setTimeout(()=>ok(pos(1.0001,10,skew)),20);
        return 1;
    };
    const mulai = Date.now();
    assert.equal((await geo.readAttendance(true,2000)).accuracy,10);
    assert.ok(Date.now()-mulai < 1000);
    // Hanya satu sampel: dipakai sebagai pilihan terakhir saat waktu habis.
    gps.watchPosition = ok=>{ok(pos(1,12,skew)); return 1;};
    assert.equal((await geo.readAttendance(true,30)).accuracy,12);
    // Dua sampel lama yang datang sekaligus tidak dianggap posisi baru.
    gps.watchPosition = ok=>{ok(pos(1.01,5,45000)); ok(pos(1.01,5,40000)); setTimeout(()=>ok(pos(1,20)),10); return 1;};
    assert.equal((await geo.readAttendance(true,500)).accuracy,20);
});

test('gangguan sesaat tidak menghentikan pencarian saat baru ada posisi lama',async()=>{
    const {gps,geo} = setup();
    gps.clearWatch = ()=>{};
    gps.watchPosition = (ok,fail)=>{
        ok(pos(1.01,12,45000));
        fail({code:2});
        setTimeout(()=>ok(pos(1,12)),20);
        return 1;
    };
    assert.equal((await geo.readAttendance(true,1000)).lat,1);
    // Tanpa posisi sama sekali, pesan gagal tetap langsung muncul.
    gps.watchPosition = (ok,fail)=>{fail({code:2}); return 1;};
    const mulai = Date.now();
    await assert.rejects(geo.readAttendance(true,1000),/belum ditemukan/);
    assert.ok(Date.now()-mulai < 500);
});
