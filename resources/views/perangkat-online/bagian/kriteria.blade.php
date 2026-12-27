@php
    $kkm = \App\Support\PerangkatHitung::kkm($p);
    $rentang = \App\Support\PerangkatHitung::rentang($kkm);
    $tingkatKktp = \App\Support\PerangkatHitung::TINGKAT_KKTP;
    $daftar = $h->tp()->filter(fn ($t) => trim((string) $t->tujuan) !== '')
        ->map(fn ($t) => ['id' => $t->uuid, 'kode' => $kode[$t->uuid], 'tujuan' => $t->tujuan, 'k' => $t->kriteria(), 'url' => route('susun.kriteria', [$p, $t])])->values();
@endphp
<div x-data="spKriteria(@js($daftar), @js(route('susun.ai.kriteria', $p)), @js($ubah))">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">Kriteria penilaian (KKTP)</h2>
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Isi satu tujuan, lalu lanjut ke berikutnya. Rentang nilai mengikuti KKTP {{ $kkm }} di Buku Guru.</p>
        </div>
        @if($ai && $ubah && $daftar->isNotEmpty())
            @if($punyaKunciAi)<button type="button" class="sp-btn" x-show="lengkap() < tp.length || jalan" :disabled="jalan" @click="isiAi()" x-text="jalan ? 'AI sedang mengisi…' : 'Isi yang kosong dengan AI'"></button>
            @else<a href="{{ route('ai.teacher.index') }}" class="sp-btn">Aktifkan bantuan AI</a>@endif
        @endif
    </div>

    @if($daftar->isEmpty())
    <p class="sp-info mt-4">Belum ada tujuan pembelajaran. Isi dulu bagian <a class="font-bold underline" href="{{ $url('tujuan') }}">Materi dan tujuan</a>.</p>
    @else
    <p class="sp-info mt-4 mb-2" role="status" x-text="lengkap() + ' dari ' + tp.length + ' tujuan sudah lengkap.'"></p>
    <p x-show="pesan" x-text="pesan" class="sp-info sp-buruk mb-2" role="alert" x-cloak></p>
    <template x-for="(t, i) in tp" :key="t.id">
        <section class="border-b sp-garis">
            <button type="button" class="sp-ah" :id="'k-' + t.id" @click="buka = buka === t.id ? null : t.id" :aria-expanded="buka === t.id">
                <span class="min-w-0 break-words"><strong x-text="t.kode"></strong> <span x-text="t.tujuan"></span></span>
                <span class="sp-chip" :class="ok(t) ? 'sp-ok' : 'sp-kurang'" x-text="ok(t) ? 'Lengkap' : 'Belum'"></span>
            </button>
            <div x-show="buka === t.id" class="pb-5 px-1">
                <fieldset :disabled="jalan || @js(! $ubah)" class="grid sm:grid-cols-2 gap-3 min-w-0">
                    @foreach($tingkatKktp as $j => $n)
                    <label class="sp-label">{{ $n }} <span class="font-normal">nilai {{ $rentang[$j] }}</span>
                        <textarea rows="3" maxlength="500" x-model="t.k[{{ $j }}]" @input="ubahan(t)" class="form-input mt-1" placeholder="Kemampuan murid pada tingkat ini"></textarea>
                    </label>
                    @endforeach
                </fieldset>
                <button type="button" class="sp-btn mt-3" x-show="i < tp.length - 1" @click="lanjut(i + 1)">Tujuan berikutnya</button>
            </div>
        </section>
    </template>
    @endif
</div>

@push('styles')
<style>
.sp-ah { display:flex; justify-content:space-between; align-items:center; gap:12px; width:100%; text-align:left; padding:14px 4px; font-size:.875rem; color:#334155; }
.sp-ah:hover { background:#f8fafc; }
.dark .sp-ah { color:#e2e8f0; }
.dark .sp-ah:hover { background:#0f172a; }
</style>
@endpush
@push('scripts')
<script>
function spKriteria(tp, urlAi, ubah){
    const kotor = new Set();
    let simpan;
    return {
        tp, jalan:false, pesan:'', buka:null,
        init(){
            this.buka = (this.tp.find(t => ! this.ok(t)) || {}).id || null;
            if (! ubah) return;
            simpan = spAutosimpan(async () => {
                let kurang;
                for (const id of [...kotor]) {
                    const t = this.tp.find(x => x.id === id);
                    kotor.delete(id);
                    try { kurang = (await spKirim(t.url, 'PUT', { kktp:[...t.k] })).kurang; }
                    catch (e) { kotor.add(id); throw e; }
                }
                return kurang;
            });
        },
        ok(t){ return t.k.every(v => v.trim()); },
        lengkap(){ return this.tp.filter(t => this.ok(t)).length; },
        ubahan(t){ kotor.add(t.id); simpan.ubah(); },
        lanjut(i){ this.buka = this.tp[i].id; this.$nextTick(() => document.getElementById('k-' + this.tp[i].id).focus()); },
        async isiAi(){
            const total = this.tp.length - this.lengkap(), tunggu = spTungguAi('AI sedang menyusun kriteria penilaian', total, 'tujuan');
            this.pesan = ''; this.jalan = true;
            let ada = false;
            try {
                if (! await simpan.flush()) throw new Error('Isian terakhir belum tersimpan. Coba lagi sebentar.');
                for (let sisa = 1; sisa > 0;) {
                    const r = await spAi(urlAi, {}, tunggu);
                    ada = ada || r.terisi > 0;
                    sisa = r.terisi ? r.sisa : 0;
                    tunggu.maju(Math.max(0, total - r.sisa));
                }
                spPesanNanti('Kriteria penilaian sudah diisi AI. Periksa satu per satu.');
                tunggu.tutup();
                location.reload();
            } catch (e) {
                tunggu.tutup();
                // Sebagian mungkin sudah tersimpan: muat ulang supaya terlihat.
                if (ada) { showToast('Sebagian kriteria sudah terisi. ' + e.message, 'info'); setTimeout(() => location.reload(), 2500); return; }
                this.pesan = e.message; this.jalan = false;
            }
        },
    };
}
</script>
@endpush
