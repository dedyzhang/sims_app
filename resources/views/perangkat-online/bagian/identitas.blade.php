@php
    $kepala = \App\Support\SchoolLetterhead::kepalaSekolah();
    $cpAwal = collect(old('cp', collect($p->cp ?? [])->map(fn ($e) => ['lama' => $e['nama'], 'nama' => $e['nama'], 'teks' => $e['teks'] ?? '', 'kode' => $e['kode'] ?? ''])->all()))
        ->map(fn ($e) => ['lama' => $e['lama'] ?? '', 'nama' => $e['nama'] ?? '', 'teks' => $e['teks'] ?? '', 'kode' => $e['kode'] ?? ''])->values();
    $cpAwal = $cpAwal->isEmpty() ? [['lama' => '', 'nama' => '', 'teks' => '', 'kode' => '']] : $cpAwal;
    $kodeAwal = \App\Support\PerangkatHitung::awalanElemen($p->namaElemen(), $p->kodeElemen());
    $opsiCp = $cpResmi['opsi'] ?? [];
    $fase = \App\Support\StandardCurriculumCp::fase((int) $p->tingkat);
@endphp
<h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">Identitas dan capaian pembelajaran</h2>
<p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Dipakai di semua dokumen.</p>
<dl class="grid sm:grid-cols-3 gap-x-5 gap-y-3 mt-4 text-sm">
    @foreach(array_filter(['Guru' => $p->guru?->nama, 'NIK' => $p->guru?->nik, 'Kelas' => $kelasDiampu->pluck('nama')->join(', ') ?: $p->romawi(), 'Fase' => $fase, 'Tahun pelajaran' => $p->tahun, 'Kepala sekolah' => $kepala]) as $l => $v)
    <div><dt class="sp-label">{{ $l }}</dt><dd class="font-semibold text-slate-800 dark:text-slate-100 break-words">{{ $v }}</dd></div>
    @endforeach
</dl>
<form method="POST" action="{{ route('susun.identitas', $p) }}" class="mt-5 border-t sp-garis pt-5" x-data="spIdentitas(@js($cpAwal), @js((object) $opsiCp), @js(($cpResmi['label'] ?? '') === 'agama' ? 'Keputusan Kepala BKPDM No. 020 Tahun 2026' : 'Keputusan Kepala BSKAP No. 046/H/KR/2025'), @js(old('cp_resmi') === '1'), @js((object) $kodeAwal))" @submit="kirim = true">
    @csrf @method('PUT')
    <input type="hidden" name="cp_resmi" :value="resmi ? 1 : 0">
    @if($errors->any())<p class="sp-info sp-buruk mb-4" role="alert">{{ $errors->first() }}</p>@endif
    <fieldset @disabled(! $ubah) class="space-y-5 min-w-0">
        <div class="grid sm:grid-cols-2 gap-4">
            <label class="sp-label">Jam pelajaran per minggu
                <input type="number" name="jp_per_minggu" min="1" max="20" value="{{ old('jp_per_minggu', $p->jp_per_minggu) }}" class="form-input mt-1">
            </label>
            <label class="sp-label">Tempat dan tanggal dokumen
                <input type="text" name="tempat_tanggal" maxlength="100" value="{{ old('tempat_tanggal', $p->tempat_tanggal) }}" class="form-input mt-1" placeholder="Contoh: Tanjungpinang, 17 Juli 2026">
            </label>
        </div>
        <div class="border-t sp-garis pt-4">
            <h3 class="font-bold text-slate-800 dark:text-slate-100">Elemen dan capaian pembelajaran</h3>
            @if(! $cpResmi)
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Mapel ini tidak ada di daftar capaian pembelajaran resmi Fase {{ $fase }}, jadi isi sendiri elemennya. Teks capaiannya boleh menyusul.</p>
            @else
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5" x-text="terpakai() ? 'Terisi otomatis dari teks resmi Fase {{ $fase }}, ' + sumber + '.{{ $ubah ? ' Boleh diubah bila perlu.' : '' }}' : 'Sudah disesuaikan dari teks resmi Fase {{ $fase }} (' + sumber + ').'"></p>
            @if($ubah && $cpResmi['label'])
            <div class="flex gap-1.5 flex-wrap items-center mt-3" role="group" aria-label="Pilih {{ $cpResmi['label'] }}">
                <span class="sp-label">{{ ucfirst($cpResmi['label']) }}</span>
                @foreach($opsiCp as $k => $o)<button type="button" class="sp-btn" :class="sama('{{ $k }}') ? 'sp-on' : ''" :aria-pressed="sama('{{ $k }}')" @click="sama('{{ $k }}') || pakai('{{ $k }}')">{{ $o['nama'] }}</button>@endforeach
            </div>
            @endif
            @endif
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-1.5">Singkatan kode dipakai di depan kode tujuan, misalnya <strong>LS</strong> menjadi <strong>LS.{{ $p->tingkat }}.1</strong>. Kosongkan bila ingin dibuat otomatis.</p>
            <p class="sp-info mt-3" x-show="resmi" x-cloak role="status">Belum disimpan. Periksa isinya, lalu tekan Simpan identitas.</p>
        </div>
        <template x-for="(e, i) in cp" :key="i">
            <div class="border-t sp-garis pt-4">
                <input type="hidden" :name="'cp[' + i + '][lama]'" :value="e.lama">
                <div class="flex gap-2 items-end flex-wrap">
                    <label class="sp-label min-w-0 basis-full sm:basis-0 sm:flex-1"><span x-text="'Elemen ' + (i + 1)"></span>
                        <input type="text" maxlength="150" :name="'cp[' + i + '][nama]'" x-model="e.nama" class="form-input mt-1 font-bold" placeholder="Contoh: Menyimak dan Berbicara">
                    </label>
                    <label class="sp-label flex-1 min-w-0 sm:flex-none sm:w-36">Singkatan kode
                        <input type="text" maxlength="6" autocomplete="off" spellcheck="false" :name="'cp[' + i + '][kode]'" x-model="e.kode" class="form-input mt-1 uppercase placeholder:normal-case" :placeholder="'Otomatis' + (otomatis(e) ? ': ' + otomatis(e) : '')">
                    </label>
                    @if($ubah)<button type="button" class="sp-btn" x-show="cp.length > 1" @click="cp.splice(i, 1)" :aria-label="'Hapus elemen ' + e.nama">Hapus</button>@endif
                </div>
                <label class="sp-label block mt-3">Capaian pembelajaran
                    <textarea rows="4" maxlength="6000" :name="'cp[' + i + '][teks]'" x-model="e.teks" class="form-input mt-1"></textarea>
                </label>
            </div>
        </template>
    </fieldset>
    @if($ubah)
    <div class="flex justify-between gap-2 flex-wrap mt-5">
        <button type="button" class="sp-btn" x-show="cp.length < 12" @click="cp.push({ lama:'', nama:'', teks:'', kode:'' })">+ Elemen</button>
        <button type="submit" :disabled="kirim" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60 ml-auto">Simpan identitas</button>
    </div>
    @endif
</form>
@push('scripts')
<script>
function spIdentitas(cp, opsi, sumber, resmi, kode){
    const khusus = cp.filter(e => e.kode).map(e => e.nama);
    const awal = cp.map(e => e.lama).filter(Boolean);
    return {
        cp, sumber, resmi, kirim:false,
        otomatis(e){ return khusus.includes(e.nama) ? '' : kode[e.nama] || ''; },
        terpakai(){ return Object.keys(opsi).some(k => this.sama(k)); },
        sama(k){ return JSON.stringify(this.cp.map(e => [e.nama, e.teks])) === JSON.stringify(opsi[k].elemen.map(e => [e.nama, e.teks])); },
        pakai(k){
            const ganti = () => {
                const lama = this.cp;
                this.cp = opsi[k].elemen.map(e => ({ lama:awal.includes(e.nama) ? e.nama : '', nama:e.nama, teks:e.teks, kode:lama.find(x => x.nama === e.nama)?.kode || '' }));
                this.resmi = true;
            };
            if (! this.cp.some(e => e.nama || e.teks)) return ganti();
            $.confirm({ title:'Ganti dengan teks resmi?', type:'orange',
                content:'Elemen dan capaian pembelajaran di halaman ini diganti. Tujuan yang elemennya tidak ada di daftar baru perlu Anda pilih ulang elemennya.',
                buttons:{ ya:{ text:'Ganti', btnClass:'btn-blue', action:ganti }, batal:{ text:'Batal' } } });
        },
    };
}
</script>
@endpush
