{{--
    Pilihan Pengawas di form Berita Acara (sesi terjadwal & entri manual lama).
    Permintaan FL 30-11-2026: SELALU bisa diganti — dulu begitu tercatat dari scan QR ruangan,
    tampil read-only. Pengawas tercatat tetap terpilih otomatis, jadi menyimpan ulang tanpa
    menyentuh dropdown TIDAK mengosongkannya. Kalau pengawas tercatat tak ada di $guruList
    (daftar guru di-cache 5 menit — mis. guru baru), tetap dimunculkan sbg opsi terpilih.
    Catatan: scan QR ruangan oleh guru lain SELAMA sesi berlangsung tetap menimpa pengawas
    (lihat UjianRuanganScanController::catatPengawasSesiAktif).
--}}
@php $idPengawas = $ba->id_guru_pengawas; @endphp
<div>
    <label class="block text-xs font-medium text-slate-500 mb-1">Pengawas</label>
    <select name="id_guru_pengawas" class="form-select">
        <option value="">— pilih pengawas —</option>
        @if($idPengawas && ! $guruList->contains('uuid', $idPengawas))
        <option value="{{ $idPengawas }}" selected>{{ $ba->pengawas?->nama ?? 'Pengawas tercatat' }}{{ $ba->pengawas?->nik ? ' — NIK ' . $ba->pengawas->nik : '' }}</option>
        @endif
        @foreach($guruList as $g)
        <option value="{{ $g->uuid }}" @selected($idPengawas === $g->uuid)>{{ $g->nama }}{{ $g->nik ? ' — NIK ' . $g->nik : '' }}</option>
        @endforeach
    </select>
    <p class="text-xs text-slate-400 mt-1">
        @if($idPengawas)
            Terisi otomatis dari guru yang scan QR ruangan — bisa diganti bila pengawasnya berbeda.
        @else
            Belum ada yang scan QR ruangan — pilih manual, atau biarkan kosong dan tunggu ada yang scan.
        @endif
    </p>
</div>
