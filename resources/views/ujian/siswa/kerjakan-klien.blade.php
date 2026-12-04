@extends('layouts.app')
@section('title', $ujian->judul)

{{-- Gerbang klien: ujian ini mewajibkan aplikasi ujian SIMS. HALAMAN INI TIDAK MEMUAT SOAL.
     Isi soal baru dikirim setelah handshake shell menghasilkan Exam Key sah. --}}
@section('content')
<div class="max-w-md mx-auto py-16 text-center space-y-4" x-data="gerbangKlien()" x-init="mulai()">
    <i data-lucide="shield-alert" class="w-14 h-14 text-amber-500 mx-auto"></i>
    <h1 class="text-lg font-bold text-slate-800 dark:text-slate-100 m-0">Gunakan Aplikasi Ujian SIMS</h1>
    <p class="text-sm text-slate-600 dark:text-slate-300 leading-relaxed m-0" x-show="!adaShell">
        Ujian "{{ $ujian->judul }}" hanya bisa dikerjakan di aplikasi ujian SIMS (Android){{ $kunciKiosk ? ' pada perangkat kiosk milik sekolah' : '' }}.
        Buka ujian ini dari aplikasi tersebut, atau hubungi pengawas.
    </p>
    <p class="text-sm text-slate-600 dark:text-slate-300 m-0" x-show="adaShell" x-text="pesan"></p>
</div>
@endsection

@push('scripts')
<script>
function gerbangKlien() {
    return {
        adaShell: !!window.SimsExamShell,
        pesan: 'Memverifikasi aplikasi ujian...',
        async mulai() {
            const sh = window.SimsExamShell;
            if (!sh) return;
            try {
                const res = await fetch({{ Js::from($urlShell) }}, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                    body: JSON.stringify({ device_id: String(sh.deviceId || ''), app_version: Number(sh.appVersion || 0), flavor: String(sh.flavor || ''), integritas: Array.isArray(sh.integritas) ? sh.integritas : [] }),
                });
                if (res.ok) { window.location.reload(); return; }
                const d = await res.json().catch(() => ({}));
                this.pesan = d.message || 'Aplikasi ujian tidak dapat diverifikasi.';
            } catch (e) {
                this.pesan = 'Gagal menghubungi server. Periksa koneksi lalu buka ulang ujian.';
            }
        },
    };
}
</script>
@endpush
