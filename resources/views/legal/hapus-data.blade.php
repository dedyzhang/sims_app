@extends('legal.layout')
@section('judul', 'Permintaan Hapus Data')
@section('isi')
<h1>Permintaan Hapus Akun dan Data</h1>
<p class="meta">Aplikasi Android "{{ $namaAplikasi }}"@if($p['developer_play']) (pengembang di Google Play: {{ $p['developer_play'] }})@endif dan portal SIMS {{ $namaSekolah }}.</p>

<p>Akun SIMS dibuat dan dikelola oleh Sekolah. Siswa, orang tua/wali, guru, atau staf dapat meminta penghapusan seluruh akun atau sebagian data.</p>

<h2>Cara mengajukan</h2>
<ol>
    <li>Hubungi {!! $kontak !!}.</li>
    <li>Sebutkan nama lengkap, peran (siswa/wali/guru/staf), username atau NIS, dan permintaan Anda: hapus seluruh akun, atau hapus data tertentu (foto dan templat wajah, token notifikasi, atau lainnya).</li>
    <li>Untuk akun siswa, permintaan diajukan atau disetujui orang tua/wali.</li>
    <li>Sekolah memverifikasi identitas, lalu memproses permintaan paling lama {{ $p['hari_proses'] }} hari kerja dan mengabari Anda.</li>
</ol>

<h2>Data yang dihapus</h2>
<ul>
    <li>Akun masuk (username, kata sandi, PIN) dan aksesnya.</li>
    <li>Foto dan templat wajah.</li>
    <li>Token notifikasi di semua perangkat.</li>
    <li>Pesan dan unggahan pribadi yang tidak menjadi bagian arsip sekolah.</li>
</ul>

<h2>Data yang tetap disimpan</h2>
<ul>
    <li>Catatan akademik dan administrasi yang wajib diarsipkan sekolah (misalnya nilai rapor, presensi, dan administrasi pembayaran) disimpan selama masa arsip yang diwajibkan, lalu dihapus atau dianonimkan.</li>
    <li>Cadangan server terhapus otomatis dalam {{ $p['hari_cadangan'] }} hari.</li>
</ul>

<h2>Data di HP</h2>
<p>Token sidik jari dan ID perangkat ujian hanya tersimpan di HP. Keduanya terhapus saat Anda mematikan login sidik jari, membersihkan data aplikasi, atau menghapus aplikasi.</p>
@endsection
