@extends('layouts.app')
@section('title', 'RPM Digital')
@include('perangkat-online.gaya')
@include('perangkat-online.gaya-daftar')
@include('perangkat-online.alat')

@php
    $s = $rpm->susunan;
    $pakaiAi = $ubah && $ai;
    $f = fn (array $kolom, array $tanya) => collect($kolom)->map(fn ($n, $k) => ['k' => $k, 'nama' => $n, 'tanya' => $tanya[$k]])->values();
    $data = \App\Support\RpmSusun::data($s) + [
        'ubah' => $ubah,
        'pakaiAi' => $pakaiAi && $punyaKunciAi,
        'mulaiAi' => $pakaiAi && $punyaKunciAi && request()->boolean('ai'),
        'profil' => (object) \App\Support\RpmSusun::PROFIL,
        'kolom' => [
            'pertemuan' => $f(\App\Support\RpmSusun::LANGKAH, ['awal' => 'Bagaimana pelajaran dibuka?', 'memahami' => 'Bagaimana murid memahami materinya?', 'mengaplikasi' => 'Apa yang dikerjakan murid untuk berlatih?', 'merefleksi' => 'Bagaimana murid melihat kembali hasil belajarnya?', 'penutup' => 'Bagaimana pelajaran ditutup?']),
            'persiapan' => $f(\App\Support\RpmSusun::PERSIAPAN, ['metode' => 'Bagaimana cara mengajarnya?', 'media' => 'Media dan teknologi apa yang dipakai?', 'murid' => 'Bagaimana kesiapan dan kebutuhan murid?', 'topik' => 'Topik apa saja yang dibahas?', 'lintas' => 'Berkaitan dengan mapel apa?', 'kemitraan' => 'Siapa yang dilibatkan?', 'lingkungan' => 'Bagaimana kelas diatur?']),
            'asesmen' => $f(\App\Support\RpmSusun::ASESMEN, ['awal' => 'Bagaimana mengecek kemampuan awal murid?', 'proses' => 'Bagaimana menilai selama belajar?', 'akhir' => 'Bagaimana menilai di akhir materi?']),
            'lampiran' => $f(\App\Support\RpmSusun::LAMPIRAN, ['awal' => 'Soal asesmen awal', 'akhir' => 'Soal asesmen akhir']),
        ],
        'tingkat' => \App\Support\PerangkatHitung::TINGKAT_KKTP,
        'mapel' => $rpm->mapel.', kelas '.$rpm->kelas,
        'beda' => $beda,
        'tpKini' => $materi ? $materi->tp->map(fn ($t) => ['id' => $t->uuid, 'kode' => $kode[$t->uuid] ?? '', 'tujuan' => trim((string) $t->tujuan), 'jp' => (int) $t->jp, 'siap' => \App\Support\RpmSusun::siap($t)])->values() : [],
        'url' => ['atur' => route('rpm.materi.atur', $rpm), 'isi' => route('rpm.materi.isi', $rpm), 'ai' => route('rpm.materi.ai', $rpm), 'soal' => route('rpm.materi.soal', $rpm), 'berkas' => route('rpm.lampiran.store', $rpm)],
        'batas' => ['n' => \App\Support\RpmSusun::BERKAS_MAKS, 'mb' => \App\Support\RpmSusun::BERKAS_MB],
    ];
@endphp

@section('content')
<div class="space-y-4" x-data="rpmSusun(@js($data))">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <h1 class="page-title break-words">RPM: <span x-text="s.sumber.materi">{{ $s['sumber']['materi'] }}</span></h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">{{ $rpm->mapel }}, kelas {{ $rpm->kelas }}, semester {{ $s['sumber']['semester'] === 1 ? 'ganjil' : 'genap' }}, <span x-text="jpTotal() + ' JP dalam ' + s.pertemuan.length + ' pertemuan'">{{ $rpm->alokasi_waktu }}</span>@unless($milik). Disusun {{ $rpm->user?->displayName() }}@endunless</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('rpm.index', $p && $milik ? ['perangkat' => $p->uuid] : []) }}" class="sp-btn">Daftar RPM</a>
            @if($ubah && $materi)<button type="button" class="sp-btn" :disabled="ai.jalan" @click="aturUlang()">Atur pertemuan</button>@endif
            <a href="{{ route('rpm.export-word', $rpm) }}" class="sp-btn">Unduh Word</a>
            <a href="{{ route('rpm.export-pdf', $rpm) }}" class="sp-btn">Unduh PDF</a>
        </div>
    </div>

    @if($ubah && ! $materi)
    <p class="sp-info">Materi ini sudah tidak ada di Perangkat Ajar. RPM ini tetap bisa diubah dan dicetak dengan data terakhirnya.</p>
    @endif
    @if($beda)
    <div class="sp-info sp-ingat flex items-center justify-between gap-3 flex-wrap" x-show="beda.length" role="status">
        <p class="min-w-0"><strong>Perangkat Ajar sudah berubah</strong> setelah RPM ini dibuat: {{ implode(', ', $beda) }}. RPM ini masih memakai data lama.</p>
        <button type="button" class="sp-btn" :disabled="ai.jalan" @click="aturUlang()">Perbarui RPM</button>
    </div>
    @endif
    @if($ubah)
    <div class="sp-info flex items-center justify-between gap-3 flex-wrap" x-show="kurang.ada || ai.jalan" x-cloak>
        <p class="min-w-0" role="status" x-text="ai.jalan ? 'AI sedang menyusun. ' + (s.pertemuan.length - kurang.pertemuan) + ' dari ' + s.pertemuan.length + ' pertemuan selesai.' : 'Belum diisi: ' + teksKurang() + '.'"></p>
        @if($pakaiAi && $punyaKunciAi)
        <button type="button" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold" x-show="! ai.jalan" @click="jalankanAi()">Isi yang kosong dengan AI</button>
        @elseif($pakaiAi)
        <a href="{{ route('ai.teacher.index') }}" class="sp-btn">Simpan API key untuk memakai AI</a>
        @endif
    </div>
    <p class="sp-info sp-buruk" x-show="ai.pesan" x-cloak x-text="ai.pesan" role="alert"></p>
    @endif

    <section class="card p-5" aria-labelledby="rpmSumber">
        <h2 id="rpmSumber" class="rpm-h">Dari Perangkat Ajar</h2>
        <p class="sp-bantu mb-3">Diambil apa adanya, tidak diubah AI.@if($milik) Untuk mengubahnya, buka <a class="underline font-semibold" href="{{ route('susun.edit', ['perangkat' => $p, 'bagian' => 'tujuan', 'semester' => $s['sumber']['semester']]) }}">Perangkat Ajar</a>.@endif</p>
        <ul class="rpm-tujuan">
            <template x-for="t in s.sumber.tp" :key="t.id"><li><span class="min-w-0 break-words"><span x-text="t.tujuan"></span> <span class="sp-bantu whitespace-nowrap" x-text="t.kode"></span></span><span class="sp-bantu sp-jam" x-text="t.jp + ' JP'"></span></li></template>
        </ul>
        <p class="text-sm text-slate-600 dark:text-slate-300 mt-2" x-show="s.sumber.sumatif" x-text="'Di akhir materi ada penilaian sumatif ' + s.sumber.sumatif + ' JP.'"></p>
        <details class="rpm-buka" x-show="s.sumber.cp.length">
            <summary>Capaian pembelajaran</summary>
            <template x-for="(e, i) in s.sumber.cp" :key="i"><p class="mt-2"><strong x-text="e.nama + '. '"></strong><span x-text="e.teks"></span></p></template>
        </details>
        <details class="rpm-buka">
            <summary>Kriteria penilaian</summary>
            <template x-for="t in s.sumber.tp" :key="t.id">
                <div class="mt-3">
                    <p class="font-semibold" x-text="t.tujuan"></p>
                    <dl class="rpm-dl mt-1"><template x-for="(k, i) in t.kktp" :key="i"><div><dt x-text="tingkat[i]"></dt><dd x-text="k || 'Belum diisi'"></dd></div></template></dl>
                </div>
            </template>
        </details>
    </section>

    <section class="card p-5" aria-labelledby="rpmSiap">
        <div class="flex items-center justify-between gap-3 mb-3"><h2 id="rpmSiap" class="rpm-h">Persiapan mengajar</h2>@if($ubah)<button type="button" class="sp-btn" :disabled="ai.jalan" @click="ubahIsi('persiapan')" aria-label="Ubah persiapan mengajar">Ubah</button>@endif</div>
        <dl class="rpm-dl">
            <div><dt>Profil lulusan</dt><dd :class="s.persiapan.profil.length ? '' : 'sp-belum'" x-text="s.persiapan.profil.map(i => profil[i]).join(', ') || 'Belum dipilih'"></dd></div>
            <template x-for="f in kolom.persiapan" :key="f.k"><div x-show="s.persiapan[f.k] || f.k === 'metode' || f.k === 'media'"><dt x-text="f.nama"></dt><dd class="whitespace-pre-line" :class="s.persiapan[f.k] ? '' : 'sp-belum'" x-text="s.persiapan[f.k] || 'Belum diisi'"></dd></div></template>
        </dl>
    </section>

    <section class="card overflow-hidden" aria-labelledby="rpmGiat">
        <h2 id="rpmGiat" class="rpm-h px-5 pt-5 pb-3">Kegiatan per pertemuan</h2>
        <template x-for="(q, i) in s.pertemuan" :key="i">
            <div class="rpm-temu">
                <h3><button type="button" :aria-expanded="buka === i" @click="buka = buka === i ? -1 : i">
                    <span class="min-w-0"><strong x-text="'Pertemuan ' + (i + 1)"></strong> <span class="sp-bantu" x-text="q.jp + ' JP, ' + q.tp.map(id => tp(id)?.kode).join(' dan ')"></span></span>
                    <span class="flex items-center gap-2"><span class="sp-chip sp-kurang" x-show="! lengkap(q)" x-text="kosong(q) ? 'Belum diisi' : 'Belum lengkap'"></span><span class="rpm-panah" :class="buka === i ? 'rpm-atas' : ''" aria-hidden="true"></span></span>
                </button></h3>
                <template x-if="buka === i">
                <div class="px-5 pb-5">
                    <p class="text-sm text-slate-600 dark:text-slate-300 mb-3"><template x-for="(id, n) in q.tp" :key="n"><span class="block" x-text="'Tujuan: ' + tp(id)?.tujuan"></span></template></p>
                    <dl class="rpm-dl"><template x-for="f in kolom.pertemuan" :key="f.k"><div><dt x-text="f.nama"></dt><dd>
                        <template x-if="! q[f.k]"><span class="sp-belum">Belum diisi</span></template>
                        <template x-if="baris(q[f.k]).length === 1"><span x-text="baris(q[f.k])[0]"></span></template>
                        <template x-if="baris(q[f.k]).length > 1"><ol class="list-decimal pl-5 space-y-1"><template x-for="(l, n) in baris(q[f.k])" :key="n"><li x-text="l"></li></template></ol></template>
                    </dd></div></template></dl>
                    @if($ubah)
                    <div class="flex gap-2 flex-wrap mt-4">
                        <button type="button" class="sp-btn" :disabled="ai.jalan" @click="ubahIsi('pertemuan', i)" x-text="kosong(q) ? 'Isi kegiatan' : 'Ubah kegiatan'"></button>
                        @if($pakaiAi && $punyaKunciAi)<button type="button" class="sp-btn" x-show="! kosong(q)" :disabled="ai.jalan" @click="ubahIsi('pertemuan', i); mintaUsulan()">Minta usulan lain</button>@endif
                    </div>
                    @endif
                </div>
                </template>
            </div>
        </template>
    </section>

    <section class="card p-5" aria-labelledby="rpmAses">
        <div class="flex items-center justify-between gap-3 mb-3"><h2 id="rpmAses" class="rpm-h">Asesmen</h2>@if($ubah)<button type="button" class="sp-btn" :disabled="ai.jalan" @click="ubahIsi('asesmen')" aria-label="Ubah asesmen">Ubah</button>@endif</div>
        <dl class="rpm-dl"><template x-for="f in kolom.asesmen" :key="f.k"><div><dt x-text="f.nama"></dt><dd class="whitespace-pre-line" :class="s.asesmen[f.k] ? '' : 'sp-belum'" x-text="s.asesmen[f.k] || 'Belum diisi'"></dd></div></template></dl>
    </section>

    <section class="card p-5" aria-labelledby="rpmLamp">
        <div class="flex items-center justify-between gap-3 mb-3">
            <div class="min-w-0"><h2 id="rpmLamp" class="rpm-h">Lampiran soal</h2><p class="sp-bantu">Boleh kosong. Yang diisi ikut tercetak di halaman lampiran.</p></div>
            @if($ubah)<button type="button" class="sp-btn" :disabled="ai.jalan" @click="ubahIsi('lampiran')" aria-label="Isi atau ubah lampiran soal" x-text="s.lampiran.awal || s.lampiran.akhir ? 'Ubah' : 'Isi soal'">Isi soal</button>@endif
        </div>
        <dl class="rpm-dl"><template x-for="f in kolom.lampiran" :key="f.k"><div><dt x-text="f.nama"></dt><dd>
            <span x-show="! s.lampiran[f.k]" class="sp-bantu">Tidak ada</span>
            <details x-show="s.lampiran[f.k]" class="rpm-buka rpm-soal"><summary>Lihat soal</summary><p class="whitespace-pre-line" x-text="s.lampiran[f.k]"></p></details>
        </dd></div></template></dl>
    </section>

    <section class="card p-5" aria-labelledby="rpmBerkas">
        <div class="flex items-center justify-between gap-3 mb-3">
            <div class="min-w-0"><h2 id="rpmBerkas" class="rpm-h">Lampiran berkas</h2><p class="sp-bantu">Berkas Anda sendiri, misalnya LKPD atau foto media. Boleh kosong. Dicetak setelah lampiran soal.</p></div>
            @if($ubah)<button type="button" class="sp-btn whitespace-nowrap" x-show="s.berkas.length < batas.n" @click="bukaUnggah()">Unggah berkas</button>@endif
        </div>
        <p class="sp-bantu" x-show="! s.berkas.length">Belum ada berkas.</p>
        <ul class="rpm-tujuan rpm-berkas">
            <template x-for="b in s.berkas" :key="b.id"><li>
                <span class="min-w-0 break-words"><span x-text="b.nama"></span> <span class="sp-bantu whitespace-nowrap" x-text="b.jenis === 'pdf' ? 'PDF, ' + b.halaman + ' halaman' : 'Gambar'"></span></span>
                <span class="flex gap-2">
                    <a class="sp-btn" :href="o.url.berkas + '/' + b.id" target="_blank" rel="noopener" :aria-label="'Lihat ' + b.nama">Lihat</a>
                    @if($ubah)<button type="button" class="sp-btn sp-merah" @click="hapusBerkas(b)" :aria-label="'Hapus ' + b.nama">Hapus</button>@endif
                </span>
            </li></template>
        </ul>
    </section>

    @can('delete', $rpm)
    <form method="POST" action="{{ route('rpm.destroy', $rpm) }}" onsubmit="return confirmDelete(this)" class="flex justify-end">@csrf @method('DELETE')<button type="submit" class="sp-btn sp-merah">Hapus RPM ini</button></form>
    @endcan

    @if($ubah)
    @includeWhen($materi, 'rpm.modal-atur')
    <template x-teleport="body">
    <div class="modal-backdrop" x-show="unggah" x-cloak @keydown.escape.window="tutupUnggah()">
        <form class="modal-box sp-modal sp-form" role="dialog" aria-modal="true" aria-labelledby="rpmUnggahJudul" novalidate @submit.prevent="kirimBerkas()" @keydown.tab="spJagaFokus($event)">
            <template x-if="unggah">
            <div class="sp-isian sp-gulir">
                <div>
                    <h2 id="rpmUnggahJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100">Unggah berkas</h2>
                    <p class="text-sm text-slate-600 dark:text-slate-300">PDF, JPG, atau PNG, paling besar <span x-text="batas.mb"></span> MB. Berkas Word disimpan dulu sebagai PDF.</p>
                </div>
                <div>
                    <label class="sp-tanya" for="rpmBerkasFile">Berkas mana yang dilampirkan?</label>
                    <input type="file" id="rpmBerkasFile" class="form-input mt-1.5" accept=".pdf,.jpg,.jpeg,.png" :disabled="unggah?.jalan" @change="pilihBerkas($event.target.files[0])">
                </div>
                <div>
                    <label class="sp-tanya" for="rpmBerkasNama">Apa nama lampirannya?</label>
                    <p class="sp-bantu">Tampil di daftar lampiran saat dicetak.</p>
                    <input type="text" id="rpmBerkasNama" class="form-input mt-1.5" maxlength="100" autocomplete="off" :value="unggah?.nama" @input="unggah.nama = $event.target.value" :disabled="unggah?.jalan">
                </div>
            </div>
            </template>
            <p x-show="unggah?.pesan" x-text="unggah?.pesan" class="px-[22px] py-3 text-sm font-semibold text-rose-700 dark:text-rose-300" role="alert"></p>
            <div class="sp-tombol sp-garis">
                <span class="flex-1"></span>
                <button type="button" class="sp-btn" :disabled="unggah?.jalan" @click="tutupUnggah()">Batal</button>
                <button type="submit" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60" :disabled="unggah?.jalan" x-text="unggah?.jalan ? 'Mengunggah…' : 'Unggah'"></button>
            </div>
        </form>
    </div>
    </template>
    <template x-teleport="body">
    <div class="modal-backdrop" x-show="form" x-cloak @keydown.escape.window="tutup()">
        <form class="modal-box sp-modal sp-form" role="dialog" aria-modal="true" aria-labelledby="rpmIsiJudul" novalidate @submit.prevent="simpan()" @keydown.tab="spJagaFokus($event)">
            <template x-if="form">
            <div class="sp-isian sp-gulir">
                <div>
                    <h2 id="rpmIsiJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100" x-text="{ pertemuan:'Kegiatan pertemuan ' + (form.ke + 1), persiapan:'Persiapan mengajar', asesmen:'Asesmen', lampiran:'Lampiran soal' }[form.bagian]"></h2>
                    <p class="text-sm text-slate-600 dark:text-slate-300" x-text="form.bagian === 'lampiran' ? 'Ketik sendiri, tempel dari Word, atau minta dibuatkan AI.' : 'Satu baris untuk satu langkah.'"></p>
                </div>
                @if($pakaiAi && $punyaKunciAi)
                <div class="sp-info flex items-center justify-between gap-3 flex-wrap" x-show="form.bagian === 'pertemuan'">
                    <p class="min-w-0 flex-1" role="status" x-text="form.minta ? 'AI sedang menyusun usulan…' : (form.usul ? 'Usulan AI sudah dimasukkan, belum disimpan.' : 'AI bisa mengusulkan kegiatan untuk pertemuan ini.')"></p>
                    <button type="button" class="sp-btn" x-show="form.lama && ! form.minta" @click="form.isi = form.lama; form.lama = null; form.usul = false">Kembalikan isian saya</button>
                    <button type="button" class="sp-btn" x-show="! form.minta" @click="mintaUsulan()" x-text="form.usul ? 'Usulan lain' : 'Minta usulan'"></button>
                </div>
                @endif
                <div x-show="form.bagian === 'persiapan'" role="group" aria-labelledby="rpmProfil">
                    <p class="sp-tanya" id="rpmProfil">Profil lulusan mana yang dilatih?</p>
                    <div class="flex gap-1.5 flex-wrap mt-2">
                        <template x-for="(n, i) in profil" :key="i"><button type="button" class="sp-btn" :class="form.profil.includes(+i) ? 'sp-on' : ''" :aria-pressed="form.profil.includes(+i)" @click="form.profil = form.profil.includes(+i) ? form.profil.filter(x => x !== +i) : [...form.profil, +i]" x-text="n"></button></template>
                    </div>
                </div>
                <template x-for="(f, n) in kolom[form.bagian]" :key="form.bagian + f.k">
                    <div>
                        <label class="sp-tanya" :for="'rpmIsi_' + f.k" x-text="f.tanya"></label>
                        <p class="sp-bantu" x-text="form.bagian === 'lampiran' ? 'Boleh kosong' : f.nama + (form.bagian === 'persiapan' && n > 1 ? ', boleh kosong' : '')"></p>
                        @if($pakaiAi && $punyaKunciAi)
                        <template x-if="form.bagian === 'lampiran'">
                        <div class="sp-info mt-2">
                            <div class="flex items-center gap-2 flex-wrap" role="group" :aria-label="'Buat ' + f.nama.toLowerCase() + ' dengan AI'">
                                <template x-for="b in [['pg', 'Pilihan ganda'], ['uraian', 'Uraian']]" :key="b[0]"><button type="button" class="sp-btn" :class="form.ai[f.k].bentuk === b[0] ? 'sp-on' : ''" :aria-pressed="form.ai[f.k].bentuk === b[0]" :disabled="form.minta" @click="form.ai[f.k].bentuk = b[0]" x-text="b[1]"></button></template>
                                <select class="form-input rpm-jumlah" aria-label="Jumlah soal" x-model.number="form.ai[f.k].jumlah" :disabled="form.minta"><option value="3">3 soal</option><option value="5">5 soal</option><option value="10">10 soal</option><option value="15">15 soal</option></select>
                                <button type="button" class="sp-btn rpm-ai" :disabled="form.minta" @click="mintaSoal(f.k)" x-text="form.minta === f.k ? 'Membuat soal…' : (form.ai[f.k].usul ? 'Buat ulang' : 'Buat dengan AI')"></button>
                                <button type="button" class="sp-btn" x-show="form.ai[f.k].lama !== null && ! form.minta" @click="form.isi[f.k] = form.ai[f.k].lama; form.ai[f.k].lama = null; form.ai[f.k].usul = false">Kembalikan isian saya</button>
                            </div>
                            <p class="mt-2" role="status" x-show="form.minta === f.k || (form.ai[f.k].usul && ! form.minta)" x-text="form.minta === f.k ? 'AI sedang membuat soal.' : (form.ai[f.k].kurang ? 'AI hanya menghasilkan ' + form.ai[f.k].kurang + ' soal yang utuh. ' : '') + 'Soal dari AI sudah dimasukkan, belum disimpan. Periksa soal dan kuncinya.'"></p>
                        </div>
                        </template>
                        @elseif($pakaiAi)
                        <a x-show="form.bagian === 'lampiran'" href="{{ route('ai.teacher.index') }}" class="sp-bantu underline">Simpan API key dulu untuk dibuatkan AI</a>
                        @endif
                        <textarea :id="'rpmIsi_' + f.k" class="form-input mt-1.5" :maxlength="form.bagian === 'lampiran' ? 15000 : 4000" :rows="form.bagian === 'lampiran' ? 9 : (form.bagian === 'pertemuan' && n < 3 ? 4 : 2)" :placeholder="form.bagian === 'lampiran' ? contohSoal : ''" x-model="form.isi[f.k]" :disabled="form.minta"></textarea>
                    </div>
                </template>
            </div>
            </template>
            <p x-show="form?.pesan" x-text="form?.pesan" class="px-[22px] py-3 text-sm font-semibold text-rose-700 dark:text-rose-300" role="alert"></p>
            <div class="sp-tombol sp-garis">
                <span class="flex-1"></span>
                <button type="button" class="sp-btn" x-show="form?.muatUlang" @click="location.reload()">Muat ulang</button>
                <button type="button" class="sp-btn" :disabled="form?.jalan" @click="tutup()">Batal</button>
                <button type="submit" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60" :disabled="form?.jalan || form?.minta" x-text="form?.jalan ? 'Menyimpan…' : 'Simpan'"></button>
            </div>
        </form>
    </div>
    </template>
    @endif
</div>
@endsection

@push('styles')
<style>
.rpm-h { font-size:1.0625rem; font-weight:700; color:#1e293b; }
.dark .rpm-h { color:#f1f5f9; }
.rpm-tujuan li { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:14px; padding:9px 0; font-size:.875rem; line-height:1.5; color:#1e293b; border-top:1px solid #eef2f6; }
.rpm-dl { font-size:.875rem; line-height:1.55; }
.rpm-dl > div { display:grid; grid-template-columns:150px minmax(0,1fr); gap:4px 18px; padding:9px 0; border-top:1px solid #eef2f6; }
.rpm-dl dt { color:#64748b; }
.rpm-dl dd { min-width:0; max-width:75ch; color:#1e293b; overflow-wrap:break-word; }
.rpm-buka { margin-top:6px; font-size:.875rem; line-height:1.6; color:#334155; }
.rpm-buka > p { max-width:75ch; }
.rpm-buka summary { display:inline-block; padding:8px 0; cursor:pointer; font-weight:600; text-decoration:underline; text-underline-offset:3px; }
.rpm-berkas li { align-items:center; }
.rpm-soal { margin-top:0; }
.rpm-soal summary { padding:0 0 4px; }
.rpm-jumlah { width:auto; min-height:40px; padding-top:0; padding-bottom:0; }
.rpm-ai { border-color:var(--cp); font-weight:700; }
.rpm-temu { border-top:1px solid #eef2f6; }
.rpm-temu h3 button { display:flex; justify-content:space-between; align-items:center; gap:12px; width:100%; min-height:52px; padding:10px 20px; text-align:left; font-size:.9375rem; color:#1e293b; }
.rpm-temu h3 button:hover { background:color-mix(in srgb, var(--cp) 6%, #fff); }
.rpm-temu h3 button:focus-visible { outline:2px solid var(--cp); outline-offset:-2px; }
.rpm-panah { width:9px; height:9px; margin:0 4px; border-right:2px solid #64748b; border-bottom:2px solid #64748b; transform:translateY(-2px) rotate(45deg); }
.rpm-panah.rpm-atas { transform:translateY(2px) rotate(225deg); }
.dark .rpm-tujuan li, .dark .rpm-dl dd, .dark .rpm-temu h3 button { color:#f1f5f9; }
.dark .rpm-tujuan li, .dark .rpm-dl > div, .dark .rpm-temu { border-color:#334155; }
.dark .rpm-dl dt { color:#94a3b8; }
.dark .rpm-buka { color:#cbd5e1; }
.dark .rpm-temu h3 button:hover { background:#334155; }
@media (max-width:640px) { .rpm-dl > div { grid-template-columns:minmax(0,1fr); gap:0; } }
</style>
@endpush

@if($ubah && ! $materi)
@push('scripts')<script>function rpmAtur(){ return { atur:null }; }</script>@endpush
@elseif(! $ubah)
@push('scripts')<script>function rpmAtur(){ return {}; }</script>@endpush
@endif
@push('scripts')
<script>
function rpmSusun(o){
    let pemicu = null, awal = '';
    const jepret = f => JSON.stringify([f.isi, f.profil]);
    const langkah = o.kolom.pertemuan.map(f => f.k);
    return {
        ...rpmAtur(),
        s:o.susunan, versi:o.versi, kurang:o.kurang, kolom:o.kolom, profil:o.profil, tingkat:o.tingkat, beda:o.beda,
        contohSoal:'1. Tulis soalnya di sini\nA. Pilihan pertama\nB. Pilihan kedua\n\nKunci jawaban\n1. A',
        o, batas:o.batas, unggah:null,
        buka:0, form:null, ai:{ jalan:false, pesan:'' },
        init(){
            if (! o.mulaiAi) return;
            const u = new URL(location.href); // supaya AI tidak jalan lagi saat halaman dimuat ulang
            u.searchParams.delete('ai'); history.replaceState(history.state, '', u);
            this.jalankanAi();
        },
        terima(r){ this.s = r.susunan; this.versi = r.versi; this.kurang = r.kurang; },
        tp(id){ return this.s.sumber.tp.find(t => t.id === id); },
        jpTotal(){ return this.s.sumber.tp.reduce((a, t) => a + t.jp, 0); },
        baris(t){ return (t || '').split('\n').map(x => x.trim()).filter(Boolean); },
        lengkap(q){ return langkah.every(k => q[k]); },
        kosong(q){ return langkah.every(k => ! q[k]); },
        teksKurang(){ return [this.kurang.pertemuan ? this.kurang.pertemuan + ' pertemuan' : '', this.kurang.persiapan ? 'persiapan mengajar' : '', this.kurang.asesmen ? 'asesmen' : ''].filter(Boolean).join(', '); },

        async jalankanAi(){
            if (this.ai.jalan) return;
            const jadi = () => this.s.pertemuan.length - this.kurang.pertemuan, tunggu = spTungguAi('AI sedang menyusun RPM', this.s.pertemuan.length, 'pertemuan');
            tunggu.maju(jadi());
            this.ai = { jalan:true, pesan:'' };
            try {
                for (let n = 0, lalu = ''; this.kurang.ada && n < 20 && lalu !== this.versi; n++) {
                    lalu = this.versi;
                    this.terima(await spAi(o.url.ai, {}, tunggu));
                    tunggu.maju(jadi());
                }
                if (! this.kurang.ada) showToast('Kegiatan selesai disusun. Periksa lagi sebelum dipakai.');
            } catch (e) { this.ai.pesan = e.message + ' Yang sudah tersusun tetap tersimpan.'; }
            this.ai.jalan = false; tunggu.tutup();
        },

        aturUlang(){
            this.bukaAtur({ baru:false, judul:'Atur pertemuan', sub:o.mapel + '. Kegiatan yang sudah ditulis ikut dipindahkan.', tp:o.tpKini, pilih:o.tpKini.filter(t => t.siap && ! this.s.lewat.includes(t.id)).map(t => t.id), per:this.s.per, catatan:this.s.catatan,
                kirim:isi => this.simpanAtur(isi) });
        },
        async simpanAtur(isi, yakin = false){
            try {
                this.terima(await spKirim(o.url.atur, 'PUT', { ...isi, versi:this.versi, yakin }));
                this.beda = []; this.buka = 0; this.atur = null;
                showToast('Pertemuan sudah diatur ulang.');
            } catch (e) {
                if (! e.data?.hilang) throw e;
                this.atur.jalan = false;
                $.confirm({ title:'Hapus kegiatan yang berlebih?', content:e.message, type:'red', buttons:{ ya:{ text:'Ya, lanjutkan', btnClass:'btn-red', action:() => { this.atur.jalan = true; this.simpanAtur(isi, true).catch(x => { this.atur.pesan = x.message; this.atur.jalan = false; }); } }, batal:{ text:'Batal' } } });
            }
        },

        ubahIsi(bagian, ke = 0){
            pemicu = document.activeElement;
            const dari = bagian === 'pertemuan' ? this.s.pertemuan[ke] : this.s[bagian];
            this.form = { bagian, ke, isi:Object.fromEntries(this.kolom[bagian].map(f => [f.k, dari[f.k] || ''])), profil:[...(dari.profil || [])], ai:{ awal:{ bentuk:'pg', jumlah:5, lama:null, usul:false, kurang:0 }, akhir:{ bentuk:'pg', jumlah:10, lama:null, usul:false, kurang:0 } }, lama:null, usul:false, minta:false, jalan:false, pesan:'', muatUlang:false };
            awal = jepret(this.form);
            setTimeout(() => document.querySelector('.sp-form textarea[id^=rpmIsi_]')?.focus(), 60);
        },
        async mintaUsulan(){
            const f = this.form, tunggu = spTungguAi('AI sedang menyusun usulan kegiatan');
            f.minta = true; f.pesan = '';
            try {
                const r = await spAi(o.url.ai, { ke:f.ke }, tunggu);
                if (! f.lama && Object.values(f.isi).some(Boolean)) f.lama = { ...f.isi };
                f.isi = { ...f.isi, ...r.usulan }; f.usul = true;
            } catch (e) { f.pesan = e.message; }
            f.minta = false; tunggu.tutup();
        },
        bukaUnggah(){
            pemicu = document.activeElement;
            this.unggah = { file:null, nama:'', otomatis:'', jalan:false, pesan:'' };
            setTimeout(() => document.getElementById('rpmBerkasFile')?.focus(), 60);
        },
        pilihBerkas(f){
            const u = this.unggah;
            u.file = f || null; u.pesan = '';
            if (! f) return;
            if (f.size > this.batas.mb * 1048576) { u.file = null; u.pesan = 'Ukuran berkas paling besar ' + this.batas.mb + ' MB.'; return; }
            const n = f.name.replace(/\.[^.]+$/, '').replace(/[_\s]+/g, ' ').trim().slice(0, 100);
            if (! u.nama.trim() || u.nama === u.otomatis) u.nama = n; // nama yang diketik guru tidak diganti
            u.otomatis = n;
        },
        tutupUnggah(){
            if (! this.unggah || this.unggah.jalan) return;
            this.unggah = null;
            this.$nextTick(() => pemicu?.isConnected && pemicu.focus());
        },
        async kirimBerkas(){
            const u = this.unggah;
            if (u.jalan) return;
            if (! u.file) { u.pesan ||= 'Pilih berkasnya dulu.'; return; }
            if (! u.nama.trim()) { u.pesan = 'Isi nama lampirannya.'; return; }
            const fd = new FormData();
            fd.append('berkas', u.file); fd.append('nama', u.nama.trim());
            u.jalan = true; u.pesan = '';
            try {
                this.terima(await spKirim(o.url.berkas, 'POST', fd));
                u.jalan = false; this.tutupUnggah();
                showToast('Berkas sudah dilampirkan.');
            } catch (e) { u.pesan = e.message; u.jalan = false; }
        },
        hapusBerkas(b){
            $.confirm({ title:'Hapus lampiran ini?', content:$('<div>').text(b.nama + ' akan dihapus dari RPM dan server.').html(), type:'red', buttons:{ ya:{ text:'Ya, hapus', btnClass:'btn-red', action:async () => {
                try { this.terima(await spKirim(o.url.berkas + '/' + b.id, 'DELETE', {})); showToast('Lampiran dihapus.'); }
                catch (e) { showToast(e.message, 'error'); }
            } }, batal:{ text:'Batal' } } });
        },
        async mintaSoal(k){
            const f = this.form, a = f.ai[k], tunggu = spTungguAi('AI sedang membuat ' + a.jumlah + ' soal');
            f.minta = k; f.pesan = '';
            try {
                const r = await spAi(o.url.soal, { untuk:k, bentuk:a.bentuk, jumlah:a.jumlah }, tunggu);
                if (! a.usul && f.isi[k].trim()) a.lama = f.isi[k]; // yang disimpan tulisan guru, bukan usulan sebelumnya
                f.isi[k] = r.usulan; a.usul = true; a.kurang = r.jadi < a.jumlah ? r.jadi : 0;
            } catch (e) { f.pesan = e.message; }
            f.minta = false; tunggu.tutup();
        },
        selesai(){ this.form = null; this.$nextTick(() => pemicu?.isConnected && pemicu.focus()); },
        tutup(){
            if (! this.form || this.form.jalan || document.querySelector('.jconfirm')) return;
            if (jepret(this.form) === awal) return this.selesai();
            $.confirm({ title:'Tutup tanpa menyimpan?', content:'Isian di jendela ini akan hilang.', type:'red', buttons:{ ya:{ text:'Ya, tutup', btnClass:'btn-red', action:() => this.selesai() }, batal:{ text:'Lanjut mengisi' } } });
        },
        async simpan(){
            const f = this.form;
            if (f.minta || f.jalan) return;
            f.jalan = true; f.pesan = '';
            try {
                this.terima(await spKirim(o.url.isi, 'PUT', { versi:this.versi, bagian:f.bagian, ...(f.bagian === 'pertemuan' ? { ke:f.ke } : {}), isi:{ ...f.isi, ...(f.bagian === 'persiapan' ? { profil:f.profil } : {}) } }));
                this.selesai();
            } catch (e) { f.pesan = e.message; f.muatUlang = !! e.muatUlang; f.jalan = false; }
        },
    };
}
</script>
@endpush
