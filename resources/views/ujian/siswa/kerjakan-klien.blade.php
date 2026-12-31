@extends('layouts.app')
@section('title', $ujian->judul)

{{-- Gerbang klien: ujian ini mewajibkan klien ujian terkunci. HALAMAN INI TIDAK MEMUAT SOAL.
     Isi soal baru dikirim setelah server menerbitkan Exam Key sah: lewat handshake shell Android/iPhone
     (window.SimsExamShell) atau bukti Browser Exam Key Safe Exam Browser (window.SafeExamBrowser). --}}
@php
    $pesanKlien = match ($kebijakan) {
        \App\Models\Ujian::KLIEN_KIOSK_ANDROID => 'aplikasi ujian SIMS pada perangkat kiosk milik sekolah',
        \App\Models\Ujian::KLIEN_SEB_IOS       => 'Safe Exam Browser dengan profil ujian dari sekolah',
        \App\Models\Ujian::KLIEN_TERKUNCI      => \App\Support\ExamKey::iosAktif()
            ? 'aplikasi ujian SIMS (Android atau iPhone) atau Safe Exam Browser dengan profil dari sekolah'
            : 'aplikasi ujian SIMS (Android) atau Safe Exam Browser (iPhone/iPad) dengan profil dari sekolah',
        default                                => 'aplikasi ujian SIMS (Android)',
    };
@endphp
@section('content')
<div class="max-w-md mx-auto py-16 text-center space-y-4" data-sims-gerbang x-data="gerbangKlien()" x-init="mulai()">
    <i data-lucide="shield-alert" class="w-14 h-14 text-amber-500 mx-auto"></i>
    <h1 class="text-lg font-bold text-slate-800 dark:text-slate-100 m-0">{{ $kebijakan === \App\Models\Ujian::KLIEN_SEB_IOS ? 'Gunakan Safe Exam Browser' : 'Gunakan Aplikasi Ujian SIMS' }}</h1>
    <p class="text-sm text-slate-600 dark:text-slate-300 leading-relaxed m-0" x-show="!adaKlien">
        Ujian "{{ $ujian->judul }}" hanya bisa dikerjakan di {{ $pesanKlien }}.
        Buka ujian ini dari aplikasi tersebut, atau hubungi pengawas.
    </p>
    <p class="text-sm text-slate-600 dark:text-slate-300 m-0" x-show="adaKlien" x-text="pesan"></p>
</div>
@endsection

@push('scripts')
<script>
function gerbangKlien() {
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const kirim = (url, body) => fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify(body),
    });
    return {
        adaKlien: !!(window.SimsExamShell || window.SafeExamBrowser?.security),
        pesan: 'Memverifikasi aplikasi ujian...',
        async selesai(res) {
            if (res.ok) { window.location.reload(); return; }
            const d = await res.json().catch(() => ({}));
            this.pesan = d.message || 'Aplikasi ujian tidak dapat diverifikasi. Hubungi pengawas.';
        },
        async mulai() {
            try {
                const sh = window.SimsExamShell;
                if (sh) {
                    await this.selesai(await kirim({{ Js::from($urlShell) }}, {
                        device_id: String(sh.deviceId || ''), app_version: Number(sh.appVersion || 0),
                        flavor: String(sh.flavor || ''), integritas: Array.isArray(sh.integritas) ? sh.integritas : [],
                    }));
                    return;
                }
                const seb = window.SafeExamBrowser?.security;
                if (!seb) return;
                const verifikasi = async () => this.selesai(await kirim({{ Js::from($urlSeb) }}, { bukti_seb: String(seb.browserExamKey || '') }));
                if (seb.browserExamKey) await verifikasi();
                else if (seb.updateKeys) seb.updateKeys(() => verifikasi().catch(() => { this.pesan = 'Gagal menghubungi server. Periksa koneksi lalu buka ulang ujian.'; }));
            } catch (e) {
                this.pesan = 'Gagal menghubungi server. Periksa koneksi lalu buka ulang ujian.';
            }
        },
    };
}
</script>
@endpush
