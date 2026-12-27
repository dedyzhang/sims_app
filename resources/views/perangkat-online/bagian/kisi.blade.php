@include('perangkat-online.gaya-daftar')
@php
    use App\Models\PerangkatKisi;
    use App\Models\PerangkatKisiSoal;
    use App\Support\KisiSoal;

    $tampil = $kisi && in_array(request('tampil'), ['kisi', 'soal'], true) ? request('tampil') : '';
    $daftarKisi = $p->kisi->where('semester', $sem)->values();
    $materiTp = $p->materi->flatMap(fn ($m) => $m->tp->map(fn ($t) => [$t->uuid, $m->nama]))->pluck(1, 0);
    // Yang membedakan dua kisi-kisi berjenis sama: materi yang diukur soalnya.
    $lingkup = $kisi ? collect() : PerangkatKisiSoal::whereIn('id_kisi', $daftarKisi->pluck('uuid'))->whereNotNull('id_tp')->distinct()->get(['id_kisi', 'id_tp'])
        ->groupBy('id_kisi')->map(fn ($g) => $materiTp->only($g->pluck('id_tp')->all())->filter()->unique()->implode(', '));
    foreach ($daftarKisi->where('status', 'disahkan') as $k) {
        $lingkup[$k->uuid] = collect($k->arsip['tp'] ?? [])->pluck('materi')->filter()->unique()->implode(', ');
    }
    // Tulis = kisi-kisi yang dibuka masih bisa diubah; membuat yang baru selalu bisa untuk gurunya.
    $tulis = $milik && (! $kisi || $kisi->bisaDiubah());
    $isi = $kisi?->isiSoal() ?? collect();
    // Pembaca hanya menerima tujuan yang dipakai soalnya, dari arsip bila sudah disahkan.
    $pilihanTp = ! $tulis ? $isi->pluck('tp')->filter()->unique('uuid')->groupBy(fn ($t) => (string) $t->materi?->nama)->map(fn ($g, $m) => [
        'materi' => $m, 'lain' => false,
        'tp' => $g->map(fn ($t) => ['id' => $t->uuid, 'kode' => collect($kisi->arsip['tp'] ?? [])->firstWhere('id', $t->uuid)['kode'] ?? $kode[$t->uuid] ?? '', 'tujuan' => $t->tujuan])->values()->all(),
    ])->values()->all() : $p->materi->sortBy(fn ($m) => $m->semester === $sem ? 0 : 1)->map(fn ($m) => [
        'materi' => $m->nama.($m->semester === $sem ? '' : ' (semester '.$namaSem[$m->semester].')'), 'lain' => $m->semester !== $sem,
        'tp' => $m->tp->filter(fn ($t) => trim((string) $t->tujuan) !== '')->map(fn ($t) => ['id' => $t->uuid, 'kode' => $kode[$t->uuid], 'tujuan' => $t->tujuan])->values()->all(),
    ])->filter(fn ($m) => $m['tp'])->values()->all();
    $spData = [
        'sem' => $sem, 'ubah' => $tulis, 'soal' => $kisi ? KisiSoal::data($kisi, $isi)['soal'] : [], 'tp' => $pilihanTp,
        'jenis' => $kisi?->jenis_penilaian, 'menit' => $kisi ? (string) (int) $kisi->alokasi_waktu : '', 'bukaAmbil' => $kisi && $tulis && request()->boolean('ambil'),
        'bentuk' => PerangkatKisiSoal::BENTUK,
        'url' => ['buat' => route('susun.kisi.store', $p), 'sumber' => route('susun.kisi.sumber', $p)] + ($kisi ? [
            'kisi' => route('susun.kisi.update', [$p, $kisi]), 'ambil' => route('susun.kisi.ambil', [$p, $kisi]), 'tulis' => route('susun.kisi.tulis', [$p, $kisi]),
            'periksa' => route('susun.kisi.periksa', [$p, $kisi]), 'soal' => route('susun.kisi.soal', [$p, $kisi, '__ID__']), 'ai' => route('susun.ai.kisi', [$p, $kisi]),
        ] : []),
    ];
@endphp
<div x-data="spKisi(@js($spData))" class="space-y-4">
    @if(! $kisi)
    <div class="card p-5 flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">Soal dan kisi-kisi</h2>
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Satu kisi-kisi untuk satu penilaian. @if($tulis)Soalnya diambil dari ujian Anda di menu Ujian atau dari bank soal.@endif</p>
        </div>
        <div class="flex gap-1.5" role="group" aria-label="Semester">
            @foreach($namaSem as $s => $n)<a href="{{ $url('kisi', ['semester' => $s]) }}" @if($s === $sem) aria-current="true" @endif class="sp-btn {{ $s === $sem ? 'sp-on' : '' }}">{{ ucfirst($n) }}</a>@endforeach
        </div>
    </div>

    @foreach($daftarKisi as $k)
    <div class="card sp-kisi">
        <span class="min-w-0">
            <strong class="block text-base text-slate-800 dark:text-slate-100">{{ $k->jenis_penilaian }}</strong>
            <span class="block text-sm text-slate-600 dark:text-slate-300 break-words">{{ $k->soal_count }} soal{{ $k->alokasi_waktu ? ', '.$k->alokasi_waktu : '' }}@if($lingkup->get($k->uuid)). Materi: {{ $lingkup[$k->uuid] }}@endif</span>
        </span>
        <span class="flex items-center gap-3 flex-wrap">
            @if($k->status !== 'draf')<span class="sp-chip {{ ['disahkan' => 'sp-ok', 'revisi' => 'sp-kurang'][$k->status] ?? '' }}">{{ \App\Models\PerangkatOnline::STATUS[$k->status] ?? $k->status }}</span>@endif
            @if($k->bisaDiubah())
            @php $siap = $k->soal_count && ! $k->belum_count && ! $k->saran_count; @endphp
            @if($k->saran_count)<span class="sp-chip sp-kurang">{{ $k->saran_count }} saran AI belum diperiksa</span>@endif
            @if($k->belum_count || ! $k->soal_count || $k->status === 'draf')<span class="sp-chip {{ $k->soal_count && ! $k->belum_count ? 'sp-ok' : 'sp-kurang' }}">{{ ! $k->soal_count ? 'Belum ada soal' : ($k->belum_count ? $k->belum_count.' soal belum lengkap' : 'Lengkap') }}</span>@endif
            @unless($siap)<a href="{{ $url('kisi', ['k' => $k->uuid, 'ambil' => 1]) }}" class="sp-btn">Ambil soal dari ujian</a>@endunless
            @endif
            @if($k->soal_count)<button type="button" class="sp-btn" @click="bukaCetak(@js($k->uuid), @js($k->jenis_penilaian), @js($k->status === 'disahkan'))" aria-label="Cetak {{ $k->jenis_penilaian }}">Cetak</button>@endif
            <a href="{{ $url('kisi', ['k' => $k->uuid]) }}" class="sp-btn" aria-label="Buka {{ $k->jenis_penilaian }}">Buka</a>
            @if($k->bisaDiubah() && $siap && $p->status === 'disahkan')<a href="{{ $url('kisi', ['k' => $k->uuid, 'ajukan' => 1]) }}" class="btn-primary sp-utama inline-flex items-center px-5 rounded-xl text-sm font-bold" aria-label="Ajukan {{ $k->jenis_penilaian }}">Ajukan</a>@endif
        </span>
    </div>
    @endforeach

    @if($daftarKisi->isEmpty())
    <div class="card p-8 text-center">
        <p class="font-bold text-slate-800 dark:text-slate-100">Belum ada kisi-kisi {{ $milik ? '' : 'yang diajukan ' }}di semester {{ $namaSem[$sem] }}</p>
        @if($tulis)
        <p class="text-sm text-slate-600 dark:text-slate-300 mt-1 mb-4">Pilih jenis penilaiannya, lalu ambil soal yang sudah diinput.</p>
        <button type="button" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold" @click="bukaKisi()">Buat kisi-kisi</button>
        @endif
    </div>
    @elseif($tulis)
    <button type="button" class="sp-btn" @click="bukaKisi()">+ Buat kisi-kisi lain</button>
    @endif

    @else
    <div class="card p-5">
        <div class="flex items-start justify-between gap-3 flex-wrap">
            <div class="min-w-0">
                <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100"><span x-text="jenis">{{ $kisi->jenis_penilaian }}</span> <span class="sp-chip align-middle {{ ['disahkan' => 'sp-ok', 'revisi' => 'sp-kurang'][$kisi->status] ?? '' }}">{{ \App\Models\PerangkatOnline::STATUS[$kisi->status] ?? $kisi->status }}</span></h2>
                <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Semester {{ $namaSem[$sem] }}, <span x-text="soal.length + ' soal' + (menit > 0 ? ', ' + menit + ' menit' : ', waktu belum diisi')"></span></p>
            </div>
            <span class="flex gap-2 flex-wrap">
                <button type="button" class="sp-btn" x-show="soal.length" @click="bukaCetak(@js($kisi->uuid), jenis, @js($kisi->status === 'disahkan'))">Cetak kisi-kisi</button>
                @if($tulis)<button type="button" class="sp-btn" @click="bukaKisi(true)">Ubah</button>@endif
                @if($tulis && ! $tampil)<button type="button" class="sp-btn" :disabled="ai.jalan" @click="bukaAmbil()">Ambil soal dari ujian</button>@endif
            </span>
        </div>
        <div class="flex gap-1.5 flex-wrap mt-4" role="group" aria-label="Tampilan">
            @foreach(['' => 'Daftar soal', 'kisi' => 'Lihat kisi-kisi', 'soal' => 'Lihat lembar soal'] as $t => $n)
            <a href="{{ $url('kisi', ['k' => $kisi->uuid] + ($t ? ['tampil' => $t] : [])) }}" @if($t === $tampil) aria-current="true" @endif class="sp-btn {{ $t === $tampil ? 'sp-on' : '' }}">{{ $n }}</a>
            @endforeach
        </div>
    </div>

    @if($tampil)
    <div class="card p-5">@include('perangkat-online.lembar.'.$tampil, ['daftar' => $isi])</div>
    @else
    @if($tulis && $pilihanTp === [])
    <p class="sp-info sp-ingat">Belum ada tujuan pembelajaran untuk dicocokkan dengan soal. Isi dulu di <a class="font-bold underline" href="{{ $url('tujuan', ['semester' => $sem]) }}">Materi dan tujuan</a>.</p>
    @endif
    <div class="sp-info flex items-center justify-between gap-3 flex-wrap" x-show="soal.length" x-cloak>
        <span role="status" x-text="ai.jalan ? 'AI sedang mengisi. Sudah ' + ai.jadi + ' dari ' + ai.total + ' soal.' : keterangan()"></span>
        @if($tulis)
        <span class="flex gap-2 flex-wrap">
            <button type="button" class="sp-btn" x-show="saran() && ! ai.jalan" @click="sudahPeriksa()">Semua saran sudah saya periksa</button>
            @if($ai && $punyaKunciAi)<button type="button" class="sp-btn" x-show="belum().length" :disabled="ai.jalan" @click="isiAi()" x-text="ai.jalan ? 'Mohon tunggu…' : 'Bantu isi dengan AI'"></button>
            @elseif($ai)<a href="{{ route('ai.teacher.index') }}" class="sp-btn" x-show="belum().length">Aktifkan bantuan AI</a>@endif
        </span>
        @endif
    </div>
    <p x-show="pesan" x-text="pesan" class="sp-info sp-buruk" role="alert" x-cloak></p>

    <section class="card sp-materi sp-lebar" x-show="soal.length" x-cloak aria-label="Daftar soal">
        <div class="sp-baris sp-barissoal sp-judulkolom" style="border-top:0" aria-hidden="true"><span>Soal</span><span>Mengukur tujuan</span><span>Level</span><span></span></div>
        <template x-for="(s, i) in soal" :key="s.id">
            <button type="button" class="sp-baris sp-barissoal" :id="'s-' + s.id" @disabled(! $tulis) :disabled="ai.jalan" @click="bukaSoal(s)">
                <span class="sp-isi"><span class="sp-no" x-text="(i + 1) + '.'"></span>
                    <span class="min-w-0 break-words"><span x-text="s.ringkas"></span><small class="sp-kecil" x-text="s.bentuk + (s.kunci ? '. Kunci: ' + potong(s.kunci, 40) : '')"></small></span></span>
                <span class="min-w-0 break-words">
                    <span :class="tpDari(s.tp) ? '' : 'sp-belum'" x-text="tpDari(s.tp) ? tpDari(s.tp).kode + ' ' + tpDari(s.tp).tujuan : 'Tujuan belum dipilih'"></span>
                    <small class="sp-kecil" :class="s.indikator ? '' : 'sp-belum'" x-text="s.indikator || 'Indikator belum diisi'"></small>
                    <span class="sp-chip sp-kurang mt-1" x-show="s.ai">Saran AI, periksa</span>
                </span>
                <span :class="s.level ? '' : 'sp-belum'" x-text="s.level ? 'Level ' + s.level : 'Belum'"></span>
                <span class="sp-tautan">{{ $tulis ? 'Isi' : '' }}</span>
            </button>
        </template>
    </section>

    <div class="card p-8 text-center" x-show="! soal.length" x-cloak>
        <p class="font-bold text-slate-800 dark:text-slate-100">Belum ada soal</p>
        @if($tulis)
        <p class="text-sm text-slate-600 dark:text-slate-300 mt-1 mb-4">Bentuk soal dan kunci jawabannya ikut terisi.</p>
        <button type="button" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold" @click="bukaAmbil()">Ambil soal dari ujian</button>
        @endif
    </div>
    @if($tulis)<button type="button" class="sp-btn" x-ref="tambah" x-show="soal.length" :disabled="ai.jalan" @click="bukaAmbil()">+ Ambil soal lagi</button>@endif
    @endif
    @endif

    @if($tulis)
    <template x-teleport="body">
    <div class="modal-backdrop" x-show="form" x-cloak @keydown.escape.window="form && ! dialogLain() && tutup()">
        <form class="modal-box sp-modal sp-form" :class="form?.jenis === 'kisi' ? '' : 'sp-modallebar'" role="dialog" aria-modal="true" aria-labelledby="spKisiJudul" novalidate @submit.prevent="kirim()" @keydown.tab="spJagaFokus($event)">

            <template x-if="form?.jenis === 'kisi'">
            <div class="sp-isian sp-gulir">
                <h2 id="spKisiJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100" x-text="form?.ada ? 'Ubah kisi-kisi' : 'Buat kisi-kisi'"></h2>
                <div role="group" aria-labelledby="spJenisLabel">
                    <p class="sp-tanya" id="spJenisLabel">Untuk penilaian apa?</p>
                    <div class="flex flex-col gap-1.5 mt-2">
                        @foreach(PerangkatKisi::JENIS as $j)<button type="button" @if($loop->first) id="spJenisPertama" @endif class="sp-btn sp-pilih sp-kiri" :class="form?.pilih === @js($j) ? 'sp-on' : ''" :aria-pressed="form?.pilih === @js($j)" @click="form.pilih = @js($j)">{{ $j }}</button>@endforeach
                    </div>
                </div>
                <div>
                    <label class="sp-tanya" for="spMenit">Berapa menit waktunya?</label>
                    <input id="spMenit" type="text" inputmode="numeric" maxlength="3" x-model="form.menit" class="form-input sp-jp mt-2 block" placeholder="60">
                </div>
            </div>
            </template>

            <template x-if="form?.jenis === 'ambil' && ! form?.dari">
            <div class="sp-isian sp-gulir">
                <h2 id="spKisiJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100">Ambil soal dari mana?</h2>
                <p class="sp-bantu" x-show="form?.sibuk">Memuat daftar…</p>
                <div x-show="! form?.sibuk" role="group" aria-labelledby="spMapelLabel">
                    <p class="sp-tanya" id="spMapelLabel">Mata pelajaran</p>
                    <div class="flex gap-1.5 flex-wrap mt-2">
                        <template x-for="m in mapelSumber()" :key="m"><button type="button" class="sp-btn" :class="form?.mapel === m ? 'sp-on' : ''" :aria-pressed="form?.mapel === m" @click="form.mapel = m" x-text="m"></button></template>
                    </div>
                </div>
                <div class="flex flex-col gap-1.5" x-show="! form?.sibuk">
                    <p class="sp-bantu" x-show="form?.sumber.some(x => x.sumber === 'ujian')">Hanya ujian Anda sendiri yang tampil di sini.</p>
                    <template x-for="d in (form?.sumber || []).filter(x => x.mapel === form?.mapel)" :key="d.id || 'bank'">
                        <button type="button" class="sp-btn sp-pilih sp-kiri" @click="pilihSumber(d)"><span class="min-w-0 break-words"><span x-text="d.nama"></span><small class="sp-kecil" x-text="d.ket"></small></span></button>
                    </template>
                    <p class="sp-bantu" x-show="! form?.sumber.some(x => x.mapel === form?.mapel)">Belum ada soal <span x-text="form?.mapel"></span> milik Anda di menu Ujian.</p>
                    <button type="button" id="spTulisSendiri" class="sp-btn sp-pilih sp-kiri" @click="bukaTulis()"><span>Tulis soal sendiri<small class="sp-kecil">Satu soal, langsung di kisi-kisi ini</small></span></button>
                </div>
            </div>
            </template>

            <template x-if="form?.jenis === 'ambil' && form?.dari">
            <div class="sp-isian sp-gulir">
                <div>
                    <h2 id="spKisiJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100">Pilih soal</h2>
                    <p class="text-sm text-slate-600 dark:text-slate-300 break-words" x-text="form?.dari.nama"></p>
                </div>
                <p class="sp-bantu" x-show="form?.sibuk && ! form?.daftar.length">Memuat soal…</p>
                <div class="flex gap-1.5" x-show="form?.daftar.length">
                    <button type="button" class="sp-btn" @click="form.pilih = form.daftar.map(x => x.id)">Pilih semua</button>
                    <button type="button" class="sp-btn" @click="form.pilih = []">Kosongkan</button>
                </div>
                <div class="flex flex-col gap-1.5">
                    <template x-for="(x, n) in form?.daftar" :key="x.id">
                        <button type="button" class="sp-btn sp-pilih sp-kiri sp-centang" :class="form?.pilih.includes(x.id) ? 'sp-on' : ''" :aria-pressed="form?.pilih.includes(x.id)" @click="alih(x.id)">
                            <i aria-hidden="true" x-text="form?.pilih.includes(x.id) ? '✓' : ''"></i>
                            <span class="min-w-0 break-words"><span x-text="(n + 1) + '. ' + x.ringkas"></span><small class="sp-kecil" x-text="x.bentuk"></small></span>
                        </button>
                    </template>
                </div>
            </div>
            </template>

            <template x-if="form?.jenis === 'soal'">
            <div class="sp-isian sp-gulir">
                <h2 id="spKisiJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100" x-text="form?.s ? 'Soal ' + (soal.indexOf(form?.s) + 1) + ' dari ' + soal.length : 'Tulis soal'"></h2>
                <div class="sp-soal" x-show="form?.s && ! form?.menulis">
                    <div x-html="form?.s?.isi.teks || ''"></div>
                    <template x-if="form?.s?.isi.opsi"><ol class="sp-opsi" type="A"><template x-for="(t, n) in form?.s.isi.opsi" :key="n"><li x-html="t"></li></template></ol></template>
                    <template x-if="form?.s?.isi.kiri"><div class="sp-pasang"><ol type="1"><template x-for="(t, n) in form?.s.isi.kiri" :key="n"><li x-html="t"></li></template></ol><ol type="a"><template x-for="(t, n) in form?.s.isi.kanan" :key="n"><li x-html="t"></li></template></ol></div></template>
                    <p class="sp-kecil mt-2 whitespace-pre-line" x-text="form?.s?.bentuk + '. Kunci: ' + (form?.s?.kunci || 'belum ada')"></p>
                    <button type="button" class="sp-btn mt-2" x-show="form?.s?.tulisan" @click="form.menulis = true">Ubah soal ini</button>
                </div>
                <template x-if="form?.menulis">
                <div class="sp-isian">
                    <div role="group" aria-labelledby="spBentukLabel">
                        <p class="sp-tanya" id="spBentukLabel">Bentuk soalnya apa?</p>
                        <div class="flex gap-1.5 flex-wrap mt-2">@foreach(PerangkatKisiSoal::BENTUK as $t => $n)<button type="button" class="sp-btn" :class="form?.tipe === '{{ $t }}' ? 'sp-on' : ''" :aria-pressed="form?.tipe === '{{ $t }}'" @click="form.tipe = '{{ $t }}'">{{ $n }}</button>@endforeach</div>
                    </div>
                    <div>
                        <label class="sp-tanya" for="spTeks">Tulis soalnya</label>
                        <p class="sp-bantu" x-show="form?.tipe !== 'essay'">Pilihan jawaban ditulis di baris berikutnya.</p>
                        <textarea id="spTeks" rows="5" maxlength="5000" x-model="form.teks" class="form-input mt-1.5"></textarea>
                    </div>
                    <div>
                        <label class="sp-tanya" for="spKunci">Kunci jawaban</label>
                        <textarea id="spKunci" rows="1" maxlength="3000" x-model="form.kunci" class="form-input mt-1.5"></textarea>
                    </div>
                </div>
                </template>
                <template x-if="form?.s">
                <div class="sp-isian">
                    <p class="sp-info sp-ingat" x-show="form?.s.ai">Isian di bawah dibantu AI. Periksa dulu, lalu simpan.</p>
                    <div role="group" aria-labelledby="spTpLabel">
                        <p class="sp-tanya" id="spTpLabel">Soal ini mengukur tujuan yang mana?</p>
                        <div class="flex items-start justify-between gap-3 mt-2" x-show="form?.tp && ! form?.gantiTp">
                            <span class="text-sm text-slate-700 dark:text-slate-200 min-w-0 break-words" x-text="tpDari(form?.tp) ? tpDari(form?.tp).kode + ' ' + tpDari(form?.tp).tujuan : ''"></span>
                            <button type="button" class="sp-btn" @click="form.gantiTp = true">Ganti</button>
                        </div>
                        <div x-show="! form?.tp || form?.gantiTp">
                            <template x-for="(m, n) in tpTampil()" :key="n">
                                <div class="mt-2">
                                    <p class="sp-bantu" x-text="m.materi"></p>
                                    <div class="flex flex-col gap-1.5 mt-1">
                                        <template x-for="t in m.tp" :key="t.id"><button type="button" class="sp-btn sp-pilih sp-kiri" :class="form?.tp === t.id ? 'sp-on' : ''" :aria-pressed="form?.tp === t.id" @click="form.tp = t.id; form.gantiTp = false" x-text="t.kode + ' ' + t.tujuan"></button></template>
                                    </div>
                                </div>
                            </template>
                            <button type="button" class="sp-btn mt-2" x-show="adaTpLain() && ! form?.semuaTp" @click="form.semuaTp = true">Tampilkan tujuan semester lain</button>
                            <p class="sp-bantu mt-2" x-show="! tp.length">Belum ada tujuan. Isi dulu di Materi dan tujuan.</p>
                        </div>
                    </div>
                    <div>
                        <label class="sp-tanya" for="spIndikator">Apa indikator soalnya?</label>
                        <p class="sp-bantu">Tulis bahan soalnya, lalu kemampuan yang diukur.</p>
                        <textarea id="spIndikator" rows="3" maxlength="1000" x-model="form.indikator" class="form-input mt-1.5" placeholder="Contoh: Disajikan teks profil singkat, murid dapat menentukan informasi rinci."></textarea>
                    </div>
                    <div role="group" aria-labelledby="spLevelLabel">
                        <p class="sp-tanya" id="spLevelLabel">Level kognitif berapa?</p>
                        <div class="flex gap-1.5 flex-wrap mt-2">@foreach(PerangkatKisiSoal::LEVEL as $n => $arti)<button type="button" class="sp-btn sp-pilih sp-kiri" :class="form?.level === {{ $n }} ? 'sp-on' : ''" :aria-pressed="form?.level === {{ $n }}" @click="form.level = {{ $n }}"><span>Level {{ $n }}<small class="sp-kecil">{{ $arti }}</small></span></button>@endforeach</div>
                    </div>
                    <div x-show="soal.length > 1">
                        <label class="sp-tanya" for="spNomor">Nomor soal</label>
                        <select id="spNomor" x-model="form.nomor" class="form-select sp-urut mt-2 block"><template x-for="n in soal.length" :key="n"><option :value="n" x-text="n" :selected="n == form?.nomor"></option></template></select>
                    </div>
                </div>
                </template>
            </div>
            </template>

            <p x-show="form?.pesan" x-text="form?.pesan" class="px-[22px] pb-3 text-sm font-semibold text-rose-700 dark:text-rose-300" role="alert"></p>
            <div class="sp-tombol sp-garis">
                <button type="button" class="sp-btn sp-merah" x-show="(form?.jenis === 'soal' && form?.s) || (form?.jenis === 'kisi' && form?.ada)" :disabled="form?.sibuk" @click="hapus()" x-text="form?.jenis === 'kisi' ? 'Hapus kisi-kisi' : 'Keluarkan soal'"></button>
                <button type="button" class="sp-btn" x-show="(form?.jenis === 'ambil' && form?.dari) || (form?.jenis === 'soal' && ! form?.s)" @click="bukaAmbil()">Sumber lain</button>
                <span class="flex-1"></span>
                <button type="button" class="sp-btn" @click="tutup()">Batal</button>
                <button type="button" class="sp-btn" x-show="form?.jenis === 'soal' && form?.s && soal.indexOf(form?.s) < soal.length - 1" :disabled="form?.sibuk" @click="kirim(true)">Simpan, soal berikutnya</button>
                <button type="submit" x-show="form?.jenis !== 'ambil' || form?.dari" :disabled="form?.sibuk || (form?.jenis === 'ambil' && ! form?.pilih.length)" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60" x-text="teksKirim()"></button>
            </div>
        </form>
    </div>
    </template>
    @endif
</div>

@push('styles')
<style>
.sp-kisi { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:16px 20px; }
.sp-barissoal { grid-template-columns:minmax(0,1fr) minmax(0,1.1fr) 62px 28px; }
.sp-kecil { display:block; font-size:.8125rem; font-weight:400; color:#64748b; line-height:1.45; margin-top:2px; }
.dark .sp-kecil { color:#94a3b8; }
.sp-modallebar { max-width:680px; }
.sp-kiri { justify-content:flex-start; }
.sp-centang i { flex:none; width:22px; height:22px; border-radius:6px; border:1.5px solid #94a3b8; display:grid; place-items:center; font-style:normal; font-size:.75rem; font-weight:700; }
.sp-centang.sp-on i { background:var(--cp); border-color:var(--cp); color:#fff; }
.sp-gulir > *, .sp-isian > * { flex-shrink:0; }
.sp-soal { max-height:260px; overflow:auto; border-radius:12px; padding:12px 14px; font-size:.875rem; color:#1e293b; background:#f8fafc; }
.dark .sp-soal { background:#0f172a; color:#e2e8f0; }
@container (max-width:560px) {
    .sp-barissoal { grid-template-columns:minmax(0,1fr) auto; }
    .sp-barissoal .sp-isi, .sp-barissoal > span:nth-child(2) { grid-column:1/-1; }
    .sp-barissoal > span:nth-child(2), .sp-barissoal > span:nth-child(3) { padding-left:26px; }
}
</style>
@endpush
@push('scripts')
<script>
function spKisi(o){
    const semuaTp = {};
    o.tp.forEach(m => m.tp.forEach(t => { semuaTp[t.id] = t; }));
    const jepret = f => JSON.stringify([f.pilih, f.menit, f.tipe, f.teks, f.kunci, f.tp, f.indikator, f.level, +f.nomor]);
    let awal = '', pemicu = null, mapelTerakhir = '';
    return {
        soal:o.soal, tp:o.tp, jenis:o.jenis, menit:o.menit, form:null, pesan:'', ai:{ jalan:false, jadi:0, total:0 },
        init(){
            if (! o.bukaAmbil) return;
            this.bukaAmbil();
            const u = new URL(location.href); // supaya jendelanya tidak terbuka lagi saat halaman dimuat ulang
            u.searchParams.delete('ambil'); history.replaceState(history.state, '', u);
        },
        tpDari(id){ return semuaTp[id]; },
        potong(t, n){ return t.length > n ? t.slice(0, n) + '…' : t; },
        belum(){ return this.soal.filter(s => ! s.lengkap); },
        saran(){ return this.soal.filter(s => s.ai).length; },
        keterangan(){
            const b = this.belum().length, a = this.saran();
            return (b ? b + ' dari ' + this.soal.length + ' soal belum lengkap.' : 'Semua soal sudah lengkap.') + (a ? ' ' + a + ' berisi saran AI yang perlu Anda periksa.' : '');
        },
        adaTpLain(){ return this.tp.some(m => m.lain) && this.tp.some(m => ! m.lain); },
        tpTampil(){ return this.adaTpLain() && ! this.form?.semuaTp ? this.tp.filter(m => ! m.lain) : this.tp; },
        terima(r){
            if (r.soal) this.soal = r.soal;
            if (r.kurang) window.dispatchEvent(new CustomEvent('sp-status', { detail:{ status:'tersimpan', kurang:r.kurang } }));
        },

        buka(f, fokus){
            if (! this.form) pemicu = document.activeElement;
            this.form = { pesan:'', sibuk:false, ...f }; awal = jepret(this.form);
            this.$nextTick(() => { document.querySelector('.sp-form .sp-gulir')?.scrollTo(0, 0); fokus && document.getElementById(fokus)?.focus({ preventScroll:true }); });
        },
        bukaKisi(ada = false){ this.buka({ jenis:'kisi', ada, pilih:ada ? this.jenis : @js(PerangkatKisi::JENIS[0]), menit:ada && this.menit > 0 ? this.menit : '' }, 'spJenisPertama'); },
        async bukaAmbil(){
            this.buka({ jenis:'ambil', dari:null, sumber:[], mapel:mapelTerakhir, daftar:[], pilih:[], sibuk:true });
            const f = this.form;
            try { const r = await spKirim(o.url.sumber, 'GET'); f.sumber = r.sumber; f.asal = r.mapel; f.mapel ||= r.mapel; } catch (e) { f.pesan = e.message; }
            f.sibuk = false;
            this.$nextTick(() => document.querySelector('.sp-form .sp-pilih')?.focus());
        },
        // Mapel perangkat ini selalu ada di depan, walau belum punya ujian.
        mapelSumber(){ return this.form?.asal ? [...new Set([this.form.asal, ...this.form.sumber.map(x => x.mapel)])] : []; },
        async pilihSumber(d){
            const f = this.form;
            mapelTerakhir = f.mapel;
            Object.assign(f, { dari:d, daftar:[], pilih:[], pesan:'', sibuk:true });
            try {
                f.daftar = (await spKirim(o.url.sumber + '?' + new URLSearchParams({ sumber:d.sumber, ...(d.id ? { id:d.id } : {}) }), 'GET')).soal;
                // Soal satu ujian biasanya dipakai semua; bank soal bercampur antartingkat, jadi dipilih sendiri.
                if (d.sumber === 'ujian') f.pilih = f.daftar.map(x => x.id);
                awal = jepret(f);
            } catch (e) { f.pesan = e.message; }
            f.sibuk = false;
        },
        alih(id){ const f = this.form; f.pilih = f.pilih.includes(id) ? f.pilih.filter(x => x !== id) : [...f.pilih, id]; },
        bukaTulis(){ this.buka({ jenis:'soal', s:null, menulis:true, tipe:'mcq', teks:'', kunci:'' }, 'spTeks'); },
        bukaSoal(s, fokus = ''){
            this.buka({ jenis:'soal', s, menulis:false, tipe:s.tipe, teks:s.isi.asli || '', kunci:s.kunci, tp:semuaTp[s.tp] ? s.tp : null, gantiTp:false, semuaTp:false, indikator:s.indikator, level:s.level, nomor:this.soal.indexOf(s) + 1 }, fokus);
            if (! fokus) this.$nextTick(() => document.querySelector('.sp-form .sp-tombol [type=submit]')?.focus({ preventScroll:true }));
        },
        dialogLain(){ return !! document.querySelector('.jconfirm'); },
        selesai(id = ''){
            this.form = null;
            this.$nextTick(() => {
                const el = document.getElementById(id) || (pemicu?.isConnected && pemicu.offsetParent ? pemicu : this.$refs.tambah);
                el?.focus({ preventScroll:true });
                el?.scrollIntoView({ block:'nearest' }); // hanya bergeser bila belum terlihat
            });
        },
        tutup(){
            if (this.form.sibuk && this.form.jenis !== 'ambil') return;
            if (this.form.jenis === 'ambil' || jepret(this.form) === awal) return this.selesai();
            this.tanya('Tutup tanpa menyimpan?', 'Isian di jendela ini akan hilang.', 'Ya, tutup', () => this.selesai(), 'Lanjut mengisi');
        },
        tanya(judul, isi, ya, jalan, tidak = 'Batal', warna = 'red'){ $.confirm({ title:judul, content:isi, type:warna, buttons:{ ya:{ text:ya, btnClass:'btn-' + warna, action:jalan }, batal:{ text:tidak } } }); },
        teksKirim(){
            const f = this.form;
            if (! f) return 'Simpan';
            if (f.sibuk && ! (f.jenis === 'ambil' && ! f.daftar.length)) return 'Menyimpan…';
            return f.jenis === 'ambil' ? (f.pilih.length ? 'Ambil ' + f.pilih.length + ' soal' : 'Pilih soal') : f.jenis === 'kisi' && ! f.ada ? 'Lanjut pilih soal' : 'Simpan';
        },

        async kirim(lanjut = false){
            const f = this.form;
            if (! f || f.sibuk || (f.jenis === 'ambil' && ! f.dari)) return;
            f.pesan = '';
            if (f.jenis === 'kisi' && f.menit !== '' && ! /^[1-9]\d*$/.test(String(f.menit).trim())) { f.pesan = 'Tulis waktunya dengan angka, misalnya 60.'; return; }
            if (f.menulis && ! f.teks.trim()) { f.pesan = 'Tulis dulu soalnya.'; document.getElementById('spTeks')?.focus(); return; }
            f.sibuk = true;
            try {
                if (f.jenis === 'kisi') {
                    const isi = { jenis_penilaian:f.pilih, menit:String(f.menit).trim() || null };
                    if (! f.ada) { location.href = (await spKirim(o.url.buat, 'POST', { ...isi, semester:o.sem })).url; return; }
                    this.terima(await spKirim(o.url.kisi, 'PUT', isi));
                    this.jenis = f.pilih; this.menit = isi.menit || '';
                    return this.selesai();
                }
                if (f.jenis === 'ambil') {
                    const r = await spKirim(o.url.ambil, 'POST', { sumber:f.dari.sumber, id:f.dari.id, soal:f.pilih });
                    this.terima(r); this.selesai();
                    showToast((r.baru ? r.baru + ' soal ditambahkan.' : '') + (r.lama ? ' ' + r.lama + ' soal yang sudah ada diperbarui isinya.' : ''));
                    return;
                }
                const tulisan = f.menulis ? { tipe:f.tipe, teks:f.teks, kunci:f.kunci } : f.s?.tulisan ? { tipe:f.s.tipe, teks:f.s.isi.asli, kunci:f.s.kunci } : {};
                if (! f.s) {
                    const r = await spKirim(o.url.tulis, 'POST', tulisan);
                    this.terima(r);
                    // Langsung lanjut mengisi kisi-kisinya.
                    return this.bukaSoal(this.soal.find(s => s.id === r.id), 'spIndikator');
                }
                const dari = this.soal.indexOf(f.s);
                this.terima(await spKirim(o.url.soal.replace('__ID__', f.s.id), 'PUT', { tp:f.tp, indikator:f.indikator, level:f.level, nomor:+f.nomor, ...tulisan }));
                const berikut = lanjut && this.soal[+f.nomor === dari + 1 ? dari + 1 : dari];
                berikut ? this.bukaSoal(berikut) : this.selesai();
            } catch (e) { f.pesan = e.message; f.sibuk = false; }
        },
        hapus(){
            const f = this.form, kisi = f.jenis === 'kisi';
            this.tanya(kisi ? 'Hapus kisi-kisi ini?' : 'Keluarkan soal ini?', kisi ? 'Semua isian kisi-kisinya ikut terhapus. Soal di ujian dan bank soal tidak berubah.' : 'Isian kisi-kisi soal ini ikut terhapus.' + (f.s.tulisan ? '' : ' Soal aslinya di ujian atau bank soal tidak berubah.'), kisi ? 'Ya, hapus' : 'Ya, keluarkan', async () => {
                f.sibuk = true;
                try {
                    const r = await spKirim(kisi ? o.url.kisi : o.url.soal.replace('__ID__', f.s.id), 'DELETE', {});
                    if (kisi) { spPesanNanti('Kisi-kisi berhasil dihapus.'); location.href = r.url; return; }
                    const i = this.soal.indexOf(f.s);
                    this.terima(r);
                    // Fokus ke soal di tempat yang dikeluarkan, bukan ke tombol di akhir daftar.
                    const dekat = this.soal[i] || this.soal[i - 1];
                    this.selesai(dekat ? 's-' + dekat.id : '');
                    showToast('Soal berhasil dikeluarkan dari kisi-kisi.');
                } catch (e) { f.pesan = e.message; f.sibuk = false; }
            });
        },

        isiAi(){
            const antre = this.belum().map(s => s.id);
            this.tanya('Bantu isi dengan AI?', 'AI mengusulkan tujuan, indikator, dan level untuk ' + antre.length + ' soal yang belum lengkap. Isian Anda tidak ditimpa. Teks soalnya dikirim ke Gemini memakai API key Anda.', 'Ya, bantu isi', async () => {
                const tunggu = spTungguAi('AI sedang mengisi kisi-kisi', antre.length, 'soal');
                this.pesan = ''; this.ai = { jalan:true, jadi:0, total:antre.length };
                try {
                    for (let i = 0; i < antre.length; i += 8) {
                        this.terima(await spAi(o.url.ai, { soal:antre.slice(i, i + 8) }, tunggu));
                        this.ai.jadi = Math.min(antre.length, i + 8);
                        tunggu.maju(this.ai.jadi);
                    }
                    showToast('Saran AI sudah diisikan. Periksa satu per satu.');
                } catch (e) { this.pesan = (this.ai.jadi ? 'Sebagian soal sudah terisi. ' : '') + e.message; }
                this.ai.jalan = false; tunggu.tutup();
            }, 'Batal', 'blue');
        },
        sudahPeriksa(){
            this.tanya('Semua saran AI sudah diperiksa?', 'Tanda "Saran AI" pada ' + this.saran() + ' soal akan dihilangkan.', 'Ya, sudah', async () => {
                try { this.terima(await spKirim(o.url.periksa, 'POST', {})); } catch (e) { this.pesan = e.message; }
            }, 'Batal', 'blue');
        },
    };
}
</script>
@endpush
