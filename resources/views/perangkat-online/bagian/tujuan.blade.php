@include('perangkat-online.gaya-daftar')
@php
    $r = $h->semester($sem);
    $spData = [
        'sem' => $sem,
        'data' => \App\Http\Controllers\PerangkatOnlineController::dataEditor($p, $sem),
        'kapasitas' => $r['kapasitas'],
        'kode' => (object) $kode,
        'elemen' => $p->namaElemen(),
        'ubah' => $ubah,
        'minggu' => $p->jp_per_minggu,
        'sumatifAwal' => $p->sumatifAwal(),
        'bukaAi' => $ai && $ubah && request()->boolean('ai'),
        'url' => ['simpan' => route('susun.tujuan', $p), 'ai' => route('susun.ai.tujuan', $p), 'usul' => route('susun.ai.usul', $p), 'pindah' => route('susun.materi.pindah', [$p, '__ID__']), 'sini' => $url('tujuan', ['semester' => $sem])],
    ];
    $lain = $sem === 1 ? 2 : 1;
@endphp
<div x-data="spTujuan(@js($spData))">
    <div class="card p-5">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">Materi dan tujuan pembelajaran</h2>
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Satu materi berisi beberapa tujuan pembelajaran.@if($ubah) Klik sebuah tujuan untuk mengubahnya. Singkatan di depan kode tujuan bisa diganti di <a class="underline" href="{{ $url('identitas') }}">Identitas dan CP</a>.@endif</p>
        </div>
        <div class="flex gap-1.5" role="group" aria-label="Semester">
            @foreach($namaSem as $s => $n)<a href="{{ $url('tujuan', ['semester' => $s]) }}" @if($s === $sem) aria-current="true" @endif class="sp-btn {{ $s === $sem ? 'sp-on' : '' }}">{{ ucfirst($n) }}</a>@endforeach
        </div>
    </div>

    @if($ubah && $p->namaElemen() === [])
    <div class="sp-info mt-4 flex items-center justify-between gap-3 flex-wrap">
        <span>Mapel ini belum punya elemen, karena tidak ada di daftar capaian pembelajaran resmi. Isi dulu elemennya, supaya tiap tujuan bisa dikelompokkan.</span>
        <a href="{{ $url('identitas') }}" class="sp-btn">Isi elemen</a>
    </div>
    @endif
    <div class="mt-5">
        <p class="text-sm text-slate-700 dark:text-slate-200">Semester {{ $namaSem[$sem] }} punya <strong x-text="kapasitas + ' jam pelajaran (JP)'"></strong></p>
        <div class="sp-jatah" aria-hidden="true"><i :style="'width:' + persen(jpMateri())"></i><i class="sp-j2" :style="'width:' + persen(jpNilai())"></i></div>
        <div class="flex gap-x-5 gap-y-1 flex-wrap items-center text-sm text-slate-600 dark:text-slate-300">
            <span class="sp-ket"><b></b>Materi <strong x-text="jpMateri() + ' JP'"></strong></span>
            <span class="sp-ket"><b class="sp-j2"></b>Penilaian sumatif <strong x-text="jpNilai() + ' JP'"></strong></span>
            <span class="sp-ket" x-show="sisa() >= 0"><b class="sp-j3"></b>Belum terpakai <strong x-text="sisa() + ' JP'"></strong></span>
        </div>
        <p class="sp-info sp-buruk mt-3" x-show="sisa() < 0" x-cloak role="status">Kelebihan <strong x-text="-sisa() + ' JP'"></strong>. Kurangi JP salah satu tujuan, atau pindahkan materi ke semester {{ $namaSem[$lain] }}.</p>
    </div>
    </div>

    <div class="space-y-4 sp-lebar">
        <template x-for="(m, i) in materi" :key="m.id">
            <section class="card sp-materi" :aria-label="'Materi ' + (i + 1)">
                <header class="sp-kepala">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-slate-500 dark:text-slate-400" x-text="'Materi ' + (i + 1) + ', ' + jumlahJp(m) + ' JP'"></p>
                        <h3 class="text-base font-bold break-words" :class="m.nama.trim() ? 'text-slate-800 dark:text-slate-100' : 'sp-belum'" x-text="m.nama.trim() || 'Materi belum diberi nama'"></h3>
                    </div>
                    @if($ubah)<button type="button" class="sp-btn" :id="'m-' + m.id" @click="bukaMateri(m)" :aria-label="'Ubah materi ' + (m.nama || (i + 1))">Ubah materi</button>@endif
                </header>

                <div class="sp-baris sp-judulkolom" x-show="m.tp.length" aria-hidden="true"><span>Tujuan pembelajaran</span><span>Elemen</span><span>Jam</span><span></span></div>
                <template x-for="(t, j) in m.tp" :key="t.id">
                    <button type="button" class="sp-baris" :id="'t-' + t.id" @disabled(! $ubah) @click="bukaTp(m, t)">
                        <span class="sp-isi"><span class="sp-no" x-text="(j + 1) + '.'"></span><span class="min-w-0 break-words" :class="t.tujuan.trim() ? '' : 'sp-belum'" x-text="t.tujuan.trim() || 'Tujuan belum ditulis'"></span></span>
                        <span class="sp-elemen" :class="t.elemen ? '' : 'sp-belum'" x-text="t.elemen || 'Belum dipilih'"></span>
                        <span class="sp-jam" :class="angka(t.jp) ? '' : 'sp-belum'" x-text="angka(t.jp) ? angka(t.jp) + ' JP' : 'Belum diisi'"></span>
                        <span class="sp-tautan">{{ $ubah ? 'Ubah' : '' }}</span>
                    </button>
                </template>
                <button type="button" class="sp-baris sp-sumatif" x-show="m.tp.length" @disabled(! $ubah) @click="bukaMateri(m, 'spSumatif')" :aria-label="'Penilaian sumatif materi ' + (m.nama || (i + 1))">
                    <span class="sp-isi"><span class="sp-no"></span><span>Penilaian sumatif</span></span>
                    <span class="sp-elemen">Di akhir materi</span>
                    <span class="sp-jam" x-text="angka(m.sumatif) ? angka(m.sumatif) + ' JP' : 'Tidak ada'"></span>
                    <span class="sp-tautan">{{ $ubah ? 'Ubah' : '' }}</span>
                </button>
                <p x-show="!m.tp.length" class="px-5 pb-3 text-sm text-slate-500 dark:text-slate-400">Belum ada tujuan di materi ini.</p>
                @if($ubah)<div class="sp-kaki"><button type="button" class="sp-btn" :id="'tt-' + m.id" @click="bukaTp(m)">+ Tambah tujuan</button></div>@endif
            </section>
        </template>

        <div x-show="!materi.length" x-cloak class="card p-8 text-center">
            <p class="font-bold text-slate-800 dark:text-slate-100">Belum ada materi di semester {{ $namaSem[$sem] }}</p>
            @if($ubah)<p class="text-sm text-slate-600 dark:text-slate-300 mt-1">Mulai dari materi pertama, lalu isi tujuan pembelajarannya.</p>@endif
        </div>

        @if($ubah)
        <div class="flex gap-2 flex-wrap mb-4" :class="materi.length ? '' : 'justify-center'">
            <button type="button" x-ref="tombolMateri" :class="materi.length ? 'sp-btn' : 'btn-primary sp-utama px-5 rounded-xl text-sm font-bold'" @click="bukaMateri()" x-text="materi.length ? '+ Tambah materi' : 'Tambah materi pertama'"></button>
            @if($ai)<button type="button" class="sp-btn" x-ref="tombolAi" @click="bukaAi()">Bantu isi dengan AI</button>@endif
        </div>
        <form method="POST" x-ref="pindah" class="hidden">@csrf</form>
        @endif
    </div>

    @if($ubah)
    {{-- Satu jendela untuk tujuan dan materi. Isian baru masuk ke daftar setelah Simpan. --}}
    <template x-teleport="body">
    <div class="modal-backdrop" x-show="form" x-cloak @keydown.escape.window="form && !dialogLain() && tutup()">
        <form class="modal-box sp-modal sp-form" role="dialog" aria-modal="true" aria-labelledby="spFormJudul" novalidate @submit.prevent="terapkan()" @keydown.tab="spJagaFokus($event)">
            <template x-if="form?.jenis === 'tp'">
            <div class="sp-isian sp-gulir">
                <div>
                    <h2 id="spFormJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100" x-text="form.t ? 'Ubah tujuan' : 'Tambah tujuan'"></h2>
                    <p class="text-sm text-slate-600 dark:text-slate-300">Materi: <span x-text="form.m.nama.trim() || 'belum diberi nama'"></span><span x-show="form.t && kode[form.t.id]" x-text="form.t ? '. Kode: ' + kode[form.t.id] : ''"></span></p>
                </div>
                <p x-show="form.kabar" x-text="form.kabar" role="status" class="rounded-xl px-4 py-3 text-sm font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200"></p>
                <div>
                    <label class="sp-tanya" for="spTujuanTeks">Setelah belajar, murid dapat …</label>
                    <textarea id="spTujuanTeks" rows="2" maxlength="500" x-model="form.tujuan" class="form-input mt-1.5" placeholder="Contoh: menulis teks deskripsi tentang sekolah"></textarea>
                    @if($ai)
                    <div x-show="! form.t || ! form.t.tujuan.trim()">
                        <div class="flex gap-1.5 flex-wrap mt-2">
                            <button type="button" class="sp-btn" @click="mintaUsul()" x-text="form.usul.length ? 'Minta pilihan lain' : form.tujuan.trim() ? 'Perbaiki dengan AI' : 'Bantu tulis dengan AI'"></button>
                            <button type="button" class="sp-btn" x-show="form.lama && form.lama !== form.tujuan" @click="form.tujuan = form.lama">Kembalikan tulisan saya</button>
                        </div>
                        <div x-show="form.usul.length" role="group" aria-labelledby="spUsulLabel" class="mt-3">
                            <p class="sp-bantu" id="spUsulLabel">Pilih salah satu, lalu ubah bila perlu. Baru tersimpan setelah Anda menekan Simpan.</p>
                            <template x-for="(u, n) in form.usul" :key="n">
                                <button type="button" class="sp-btn sp-pilih sp-usul" :id="'spUsul' + n" :class="form.tujuan === u.tujuan ? 'sp-on' : ''" :aria-pressed="form.tujuan === u.tujuan" @click="pakaiUsul(u)"><span x-text="u.tujuan"></span><small x-text="(u.elemen ? u.elemen + ', ' : '') + u.jp + ' JP'"></small></button>
                            </template>
                        </div>
                    </div>
                    @endif
                </div>
                <div x-show="elemen.length > 1" role="group" aria-labelledby="spElemenLabel">
                    <p class="sp-tanya" id="spElemenLabel">Termasuk elemen yang mana?</p>
                    <p class="sp-bantu">Elemen adalah bagian capaian pembelajaran {{ $p->pelajaran?->nama }}. Pilih satu.</p>
                    <div class="flex gap-1.5 flex-wrap mt-2">
                        <template x-for="(e, n) in elemen" :key="n">
                            <button type="button" class="sp-btn sp-pilih" :class="form.elemen === e ? 'sp-on' : ''" :aria-pressed="form.elemen === e" @click="form.elemen = e" x-text="e"></button>
                        </template>
                    </div>
                </div>
                <p class="sp-bantu" x-show="! elemen.length">Elemen belum ada. Tujuan ini tetap bisa disimpan, elemennya dipilih setelah Anda mengisinya di Identitas dan CP.</p>
                <div class="sp-duakolom">
                <div>
                    <label class="sp-tanya" for="spJam">Berapa jam pelajaran?</label>
                    <p class="sp-bantu">Satu minggu <span x-text="minggu"></span> JP. <span x-text="sisaForm() < 0 ? 'Kelebihan ' + (-sisaForm()) + ' JP.' : 'Sisa semester ' + sisaForm() + ' JP.'" :class="sisaForm() < 0 ? 'sp-belum' : ''"></span></p>
                    <div class="flex gap-1.5 mt-2">
                        <button type="button" class="sp-btn sp-titik" aria-label="Kurangi satu JP" @click="form.jp = Math.max(0, angka(form.jp) - 1)">−</button>
                        <input id="spJam" type="text" inputmode="numeric" maxlength="3" x-model="form.jp" class="form-input sp-jp" placeholder="0">
                        <button type="button" class="sp-btn sp-titik" aria-label="Tambah satu JP" @click="form.jp = Math.min(200, angka(form.jp) + 1)">+</button>
                    </div>
                </div>
                <div x-show="form.t && form.banyak > 1">
                    <label class="sp-tanya" for="spUrutTp">Urutan ke berapa?</label>
                    <p class="sp-bantu" x-text="'Dari ' + form.banyak + ' tujuan di materi ini.'"></p>
                    <select id="spUrutTp" x-model="form.urutan" class="form-select sp-urut mt-2"><template x-for="n in form.banyak" :key="n"><option :value="n" x-text="n" :selected="n == form.urutan"></option></template></select>
                </div>
                </div>
            </div>
            </template>

            <template x-if="form?.jenis === 'materi'">
            <div class="sp-isian sp-gulir">
                <h2 id="spFormJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100" x-text="form.nilaiSaja ? 'Penilaian sumatif' : (form.m ? 'Ubah materi' : 'Tambah materi')"></h2>
                <p class="text-sm text-slate-600 dark:text-slate-300" x-show="form.nilaiSaja">Materi: <span x-text="form.nama.trim() || 'belum diberi nama'"></span></p>
                <div x-show="! form.nilaiSaja">
                    <label class="sp-tanya" for="spMateriNama">Nama materi</label>
                    <input id="spMateriNama" type="text" maxlength="150" x-model="form.nama" class="form-input mt-1.5" placeholder="Contoh: Perkenalan diri">
                </div>
                <div class="sp-duakolom" x-show="form.m">
                <div>
                    <label class="sp-tanya" for="spSumatif">Jam penilaian sumatif</label>
                    <p class="sp-bantu">Ulangan di akhir materi ini. Isi 0 bila tidak ada.</p>
                    <div class="flex gap-1.5 mt-2">
                        <button type="button" class="sp-btn sp-titik" aria-label="Kurangi satu JP" @click="form.sumatif = Math.max(0, angka(form.sumatif) - 1)">−</button>
                        <input id="spSumatif" type="text" inputmode="numeric" maxlength="2" x-model="form.sumatif" class="form-input sp-jp" placeholder="0">
                        <button type="button" class="sp-btn sp-titik" aria-label="Tambah satu JP" @click="form.sumatif = Math.min(40, angka(form.sumatif) + 1)">+</button>
                    </div>
                </div>
                <div x-show="! form.nilaiSaja && form.banyak > 1">
                    <label class="sp-tanya" for="spUrutMateri">Urutan ke berapa?</label>
                    <p class="sp-bantu" x-text="'Dari ' + form.banyak + ' materi di semester ini.'"></p>
                    <select id="spUrutMateri" x-model="form.urutan" class="form-select sp-urut mt-2"><template x-for="n in form.banyak" :key="n"><option :value="n" x-text="n" :selected="n == form.urutan"></option></template></select>
                </div>
                </div>
                <div x-show="form.m && ! form.nilaiSaja" role="group" aria-labelledby="spSemLabel">
                    <p class="sp-tanya" id="spSemLabel">Diajarkan di semester</p>
                    <div class="flex gap-1.5 mt-2">
                        @foreach($namaSem as $s => $n)<button type="button" class="sp-btn" :class="form.semester === {{ $s }} ? 'sp-on' : ''" :aria-pressed="form.semester === {{ $s }}" @click="form.semester = {{ $s }}">{{ ucfirst($n) }}</button>@endforeach
                    </div>
                </div>
            </div>
            </template>

            <p x-show="form?.pesan" x-text="form?.pesan" class="px-[22px] pb-3 text-sm font-semibold text-rose-700 dark:text-rose-300" role="alert"></p>
            <div class="sp-tombol sp-garis">
                <button type="button" class="sp-btn sp-merah" x-show="form?.jenis === 'tp' ? form.t : form?.jenis === 'materi' && form.m && ! form.nilaiSaja" @click="hapus()">Hapus</button>
                <span class="flex-1"></span>
                <button type="button" class="sp-btn" @click="tutup()">Batal</button>
                <button type="button" class="sp-btn" x-show="form?.jenis === 'tp' && !form.t" @click="terapkan(true)">Simpan, tambah lagi</button>
                <button type="submit" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold" x-text="form?.jenis === 'materi' && !form.m ? 'Lanjut isi tujuan' : 'Simpan'"></button>
            </div>
        </form>
    </div>
    </template>
    @endif

    @if($ai && $ubah)
    <template x-teleport="body">
    <div class="modal-backdrop" x-show="ai.buka" x-cloak @keydown.escape.window="tutupAi()">
        <div class="modal-box sp-modal" role="dialog" aria-modal="true" aria-labelledby="spAiJudul" @keydown.tab="spJagaFokus($event)">
            <h2 id="spAiJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100">Bantu isi dengan AI</h2>
            @if($punyaKunciAi)
            <label class="sp-label">Nama materi semester {{ $namaSem[$sem] }}, satu baris satu materi
                <textarea rows="5" x-ref="aiTeks" x-model="ai.teks" :disabled="ai.jalan" class="form-input mt-1" placeholder="Perkenalan diri&#10;Kegiatan sehari-hari"></textarea>
            </label>
            <p class="text-sm text-slate-600 dark:text-slate-300">AI menambahkan usulan tujuan, JP, dan kriteria. Isian Anda tidak ditimpa, dan semua usulan bisa diubah.</p>
            <p x-show="ai.pesan" x-text="ai.pesan" class="text-sm font-semibold text-rose-700 dark:text-rose-300" role="alert"></p>
            <div class="flex gap-2 justify-end">
                <button type="button" class="sp-btn" :disabled="ai.jalan" @click="tutupAi()">Batal</button>
                <button type="button" :disabled="ai.jalan || !ai.teks.trim()" @click="jalankanAi()" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60" x-text="ai.jalan ? 'AI sedang menyusun…' : 'Buat usulan'"></button>
            </div>
            @else
            <p class="text-sm text-slate-600 dark:text-slate-300">Bantuan AI memakai API key Gemini milik Anda. Simpan dulu di menu Asisten Guru, lalu kembali ke sini.</p>
            <div class="flex gap-2 justify-end">
                <button type="button" class="sp-btn" @click="tutupAi()">Nanti saja</button>
                <a href="{{ route('ai.teacher.index') }}" class="btn-primary sp-utama inline-flex items-center px-5 rounded-xl text-sm font-bold">Buka Asisten Guru</a>
            </div>
            @endif
        </div>
    </div>
    </template>
    @endif
</div>

@push('scripts')
<script>
function spTujuan(o){
    const angka = v => Math.max(0, parseInt(v, 10) || 0);
    // crypto.randomUUID tidak ada bila sekolah membuka lewat http.
    const uuid = () => ([1e7]+-1e3+-4e3+-8e3+-1e11).replace(/[018]/g, c => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16));
    const satu = o.elemen.length === 1 ? o.elemen[0] : '';
    const jepret = f => JSON.stringify([f.tujuan, f.elemen, angka(f.jp), f.nama, +f.urutan, f.semester, angka(f.sumatif)]);
    let simpan, awal = '', pemicu = null;
    return {
        angka, versi:o.data.versi, kapasitas:o.kapasitas, kode:o.kode, elemen:o.elemen, minggu:o.minggu,
        materi:o.data.materi, form:null,
        ai:{ buka:false, jalan:false, teks:'', pesan:'' },
        init(){
            if (! o.ubah) return;
            simpan = spAutosimpan(async () => {
                const r = await spKirim(o.url.simpan, 'PUT', this.isi());
                this.versi = r.versi; this.kode = r.kode;
                return r.kurang;
            });
            if (o.bukaAi) this.bukaAi();
        },
        isi(){
            return { semester:o.sem, versi:this.versi,
                materi:this.materi.map(m => ({ id:m.id, nama:m.nama, sumatif:Math.min(40, angka(m.sumatif)), tp:m.tp.map(t => ({ id:t.id, elemen:t.elemen, tujuan:t.tujuan, jp:Math.min(200, angka(t.jp)) })) })) };
        },
        jumlahJp(m){ return m.tp.reduce((a, t) => a + angka(t.jp), 0); },
        jpMateri(){ return this.materi.reduce((a, m) => a + this.jumlahJp(m), 0); },
        // Materi tanpa tujuan belum masuk Prosem, jadi jam sumatifnya juga belum dihitung.
        jpNilai(){ return this.materi.reduce((a, m) => a + (m.tp.length ? angka(m.sumatif) : 0), 0); },
        sisa(){ return this.kapasitas - this.jpMateri() - this.jpNilai(); },
        sisaForm(){ const f = this.form; return this.sisa() + angka(f?.t?.jp) - angka(f?.jp) - (f?.m && ! f.m.tp.length ? angka(f.m.sumatif) : 0); },
        persen(n){ return Math.min(100, 100 * n / Math.max(1, this.kapasitas, this.jpMateri() + this.jpNilai())) + '%'; },
        catat(){ simpan.ubah(); return simpan.flush(); },

        buka(f, fokus){
            if (! this.form) pemicu = document.activeElement;
            this.form = { pesan:'', kabar:'', ...f }; awal = jepret(this.form);
            this.$nextTick(() => { document.querySelector('.sp-form .sp-gulir')?.scrollTo(0, 0); document.getElementById(fokus)?.focus({ preventScroll:true }); });
        },
        bukaTp(m, t = null){
            this.buka({ jenis:'tp', m, t, tujuan:t?.tujuan || '', elemen:t ? t.elemen : satu, jp:angka(t?.jp) || '', urutan:t ? m.tp.indexOf(t) + 1 : 0, banyak:m.tp.length, usul:[], sudah:[], lama:'', elemenUsul:'', jpUsul:0 }, 'spTujuanTeks');
        },
        async mintaUsul(){
            const f = this.form;
            if (! f.m.nama.trim()) { f.pesan = 'Beri nama materinya dulu, supaya AI tahu bahasannya.'; return; }
            const tulisan = f.sudah.includes(f.tujuan) ? '' : f.tujuan.trim(), tunggu = spTungguAi('AI sedang menulis pilihan tujuan');
            f.pesan = '';
            try {
                const r = await spAi(o.url.usul, { materi:f.m.nama.trim(), tulisan, elemen:f.elemen && f.elemen !== f.elemenUsul ? f.elemen : null, sisa:this.sisaForm() + angka(f.jp),
                    ada:[...f.m.tp.map(t => t.tujuan.trim()), ...f.sudah].filter(Boolean).slice(-60) }, tunggu);
                if (tulisan) f.lama = f.tujuan;
                f.usul = r.usul; f.sudah.push(...r.usul.map(u => u.tujuan));
                setTimeout(() => document.getElementById('spUsul0')?.focus(), 90);
            } catch (e) { f.pesan = e.dibaca ? '' : e.message; }
            tunggu.tutup();
        },
        // Elemen dan JP yang dipilih guru sendiri tidak diganti.
        pakaiUsul(u){
            const f = this.form;
            f.tujuan = u.tujuan;
            if (u.elemen && (! f.elemen || f.elemen === f.elemenUsul)) f.elemen = f.elemenUsul = u.elemen;
            if (! angka(f.jp) || angka(f.jp) === f.jpUsul) f.jp = f.jpUsul = u.jp;
        },
        bukaMateri(m = null, fokus = 'spMateriNama'){
            this.buka({ jenis:'materi', nilaiSaja:fokus === 'spSumatif', m, nama:m?.nama || '', urutan:m ? this.materi.indexOf(m) + 1 : 0, banyak:this.materi.length, semester:o.sem, sumatif:m ? angka(m.sumatif) : o.sumatifAwal }, fokus);
        },
        dialogLain(){ return !! document.querySelector('.jconfirm'); },
        selesai(id = ''){
            this.form = null;
            this.$nextTick(() => {
                const el = document.getElementById(id) || (pemicu?.isConnected ? pemicu : this.$refs.tombolMateri);
                el?.focus({ preventScroll:true });
                el?.scrollIntoView({ block:'nearest' }); // hanya bergeser bila belum terlihat
            });
        },
        tutup(){
            if (jepret(this.form) === awal) return this.selesai();
            this.tanya('Tutup tanpa menyimpan?', 'Isian di jendela ini akan hilang.', 'Ya, tutup', () => this.selesai(), 'Lanjut mengisi');
        },
        letakkan(list, x, ke){ const i = list.indexOf(x); if (i !== ke) { list.splice(i, 1); list.splice(ke, 0, x); } },

        async terapkan(lagi = false){
            const f = this.form;
            if (! f) return;
            if (f.jenis === 'tp') {
                if (! f.tujuan.trim()) { f.pesan = 'Tulis dulu tujuannya.'; document.getElementById('spTujuanTeks').focus(); return; }
                const isi = { tujuan:f.tujuan.trim(), elemen:f.elemen, jp:Math.min(200, angka(f.jp)) };
                if (f.t) { Object.assign(f.t, isi); this.letakkan(f.m.tp, f.t, f.urutan - 1); }
                else f.m.tp.push({ id:uuid(), ...isi });
                if (lagi) {
                    this.bukaTp(f.m);
                    const baru = this.form, ke = f.m.tp.length;
                    // Bilah status ada di belakang jendela, jadi hasilnya ditulis di jendelanya.
                    if (await this.catat()) baru.kabar = 'Tujuan ke-' + ke + ' berhasil disimpan. Silakan isi tujuan berikutnya.';
                    else baru.pesan = 'Tujuan tadi belum tersimpan. Tutup jendela ini untuk melihat penyebabnya.';
                    return;
                }
                this.selesai();
            } else {
                if (! f.nilaiSaja && ! f.nama.trim()) { f.pesan = 'Tulis dulu nama materinya.'; document.getElementById('spMateriNama').focus(); return; }
                if (! f.m) {
                    this.materi.push({ id:uuid(), nama:f.nama.trim(), sumatif:o.sumatifAwal, tp:[] });
                    this.catat();
                    return this.bukaTp(this.materi.at(-1));
                }
                f.m.nama = f.nama.trim();
                f.m.sumatif = Math.min(40, angka(f.sumatif));
                this.letakkan(this.materi, f.m, f.urutan - 1);
                this.selesai();
                if (f.semester !== o.sem) return this.pindah(f.m);
            }
            if (await this.catat()) showToast(f.jenis === 'tp' ? 'Tujuan pembelajaran berhasil disimpan.' : 'Materi berhasil disimpan.');
        },
        tanya(judul, isi, ya, jalan, tidak = 'Batal'){ $.confirm({ title:judul, content:isi, type:'red', buttons:{ ya:{ text:ya, btnClass:'btn-red', action:jalan }, batal:{ text:tidak } } }); },
        hapus(){
            const f = this.form, list = f.jenis === 'tp' ? f.m.tp : this.materi, x = f.jenis === 'tp' ? f.t : f.m;
            this.tanya(f.jenis === 'tp' ? 'Hapus tujuan ini?' : 'Hapus materi ini?', f.jenis === 'tp' ? 'Kriteria penilaiannya ikut terhapus.' : 'Semua tujuan dan kriteria di dalamnya ikut terhapus.', 'Ya, hapus', () => {
                const i = list.indexOf(x);
                list.splice(i, 1);
                // Fokus ke isian di tempat yang dihapus, bukan ke tombol di akhir halaman.
                const dekat = list[i] || list[i - 1], tp = f.jenis === 'tp';
                this.selesai(dekat ? (tp ? 't-' : 'm-') + dekat.id : tp ? 'tt-' + f.m.id : '');
                // Berhasil baru diumumkan setelah server menyimpan; bila gagal, bilah "Belum tersimpan" yang muncul.
                this.catat().then(ok => ok && showToast(f.jenis === 'tp' ? 'Tujuan pembelajaran berhasil dihapus.' : 'Materi berhasil dihapus.'));
            });
        },
        async pindah(m){
            if (! await this.catat()) return;
            this.$refs.pindah.action = o.url.pindah.replace('__ID__', m.id);
            this.$refs.pindah.submit();
        },
        bukaAi(){
            this.ai = { buka:true, jalan:false, pesan:'', teks:this.materi.filter(m => m.nama.trim() && !m.tp.some(t => t.tujuan.trim())).map(m => m.nama.trim()).join('\n') };
            setTimeout(() => this.$refs.aiTeks?.focus(), 60);
        },
        tutupAi(){ if (this.ai.buka && ! this.ai.jalan) { this.ai.buka = false; this.$refs.tombolAi?.focus(); } },
        async jalankanAi(){
            const tunggu = spTungguAi('AI sedang menyusun tujuan pembelajaran');
            this.ai.pesan = ''; this.ai.jalan = true;
            try {
                if (! await simpan.flush()) throw new Error('Isian terakhir belum tersimpan. Coba lagi sebentar.');
                const r = await spAi(o.url.ai, { semester:o.sem, materi:this.ai.teks.split('\n').map(x => x.trim()).filter(Boolean) }, tunggu);
                simpan.buang();
                spPesanNanti(r.jumlah + ' usulan tujuan ditambahkan. Periksa satu per satu.');
                tunggu.tutup();
                location.href = o.url.sini;
            } catch (e) { this.ai.pesan = e.message; this.ai.jalan = false; tunggu.tutup(); }
        },
    };
}
</script>
@endpush
