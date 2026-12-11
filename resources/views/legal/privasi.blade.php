@extends('legal.layout')
@section('judul', 'Kebijakan Privasi')
@section('isi')
<h1>Kebijakan Privasi</h1>
<p class="meta">SIMS {{ $namaSekolah }} · Berlaku sejak {{ $p['berlaku_sejak'] }} · Berlaku untuk portal SIMS {{ url('/') }} dan aplikasi Android "{{ $namaAplikasi }}"@if($p['paket_android']) (<code>{{ $p['paket_android'] }}</code>)@endif.</p>

<p>Data pribadi di SIMS dikelola oleh {{ $pengelola }}@if($p['alamat']), {{ $p['alamat'] }}@endif ("Sekolah"). Kebijakan ini menjelaskan data apa yang diproses, untuk apa, siapa yang dapat mengaksesnya, berapa lama disimpan, dan hak Anda, dengan mengacu pada UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi dan Kebijakan Data Pengguna Google Play. Pertanyaan tentang data pribadi dapat disampaikan melalui {!! $kontak !!}.</p>

<h2>1. Pengguna</h2>
<p>SIMS hanya untuk warga sekolah yang akunnya dibuat oleh Sekolah: siswa, orang tua/wali, guru, dan staf. Tidak ada pendaftaran akun mandiri. SIMS tidak menampilkan iklan dan tidak menjual data.</p>

<h2>2. Data yang diproses dan tujuannya</h2>
<table>
    <thead><tr><th>Data</th><th>Tujuan</th></tr></thead>
    <tbody>
    <tr><td>Identitas akun: nama, username, NIS atau NIK, kelas/peran</td><td>Masuk, menampilkan data sesuai peran, administrasi sekolah</td></tr>
    <tr><td>Kata sandi dan PIN</td><td>Verifikasi saat masuk. Disimpan di server dalam bentuk hash; aplikasi Android tidak menyimpannya.</td></tr>
    <tr><td>Data akademik: jadwal, presensi, nilai, tugas, materi kelas, ujian dan jawabannya</td><td>Penyelenggaraan pembelajaran dan penilaian</td></tr>
    <tr><td>Foto dan templat wajah</td><td>Verifikasi kehadiran dan identitas peserta ujian. Diambil hanya saat pengguna mendaftarkan wajah atau memindai wajah, dengan kamera yang diizinkan pengguna. Templat wajah adalah data biometrik (data pribadi spesifik) dan hanya dipakai untuk pencocokan di SIMS.</td></tr>
    <tr><td>Lokasi GPS saat absen QR</td><td>Memastikan absen dilakukan di area sekolah. Diambil hanya saat absen, bukan pelacakan terus-menerus.</td></tr>
    <tr><td>Pesan, forum, pengumuman, dan unggahan</td><td>Komunikasi antara sekolah, guru, siswa, dan wali</td></tr>
    <tr><td>Administrasi keuangan sekolah (tagihan dan bukti pembayaran)</td><td>Pencatatan pembayaran sekolah</td></tr>
    <tr><td>Pesan ke Asisten AI sekolah</td><td>Menjawab pertanyaan pengguna. Teks yang diketik dikirim ke penyedia model AI untuk diproses.</td></tr>
    <tr><td>Token notifikasi perangkat (Firebase Cloud Messaging)</td><td>Mengirim pemberitahuan sekolah ke HP, dikaitkan dengan akun setelah masuk</td></tr>
    <tr><td>Data Mode Ujian di aplikasi: ID perangkat acak, status keamanan perangkat (root, emulator, USB debugging), catatan pelanggaran ujian</td><td>Mencegah kecurangan ujian dan memastikan satu sesi ujian hanya aktif di satu perangkat</td></tr>
    <tr><td>Catatan teknis: alamat IP, jenis browser, waktu akses, log aktivitas</td><td>Keamanan akun dan penanganan gangguan</td></tr>
    </tbody>
</table>
<p>Login sidik jari di aplikasi Android diverifikasi oleh Android; sidik jari tidak pernah dikirim ke Sekolah. Aplikasi Android tidak mengakses kontak, SMS, log panggilan, atau mikrofon, dan tidak membaca berkas di perangkat kecuali yang Anda pilih sendiri.</p>

<h2>3. Izin aplikasi Android</h2>
<ul>
    <li><strong>Notifikasi</strong> — menampilkan pemberitahuan sekolah; bisa dimatikan di Pengaturan.</li>
    <li><strong>Kamera</strong> — hanya saat halaman SIMS memakai kamera (pendaftaran/pindai wajah, scan QR); boleh ditolak.</li>
    <li><strong>Lokasi</strong> — hanya saat absen QR meminta posisi untuk memastikan Anda di area sekolah; boleh ditolak, tanpa pelacakan di latar belakang.</li>
    <li><strong>Berkas</strong> — hanya berkas yang Anda pilih sendiri saat mengunggah, dan unduhan yang Anda minta.</li>
    <li><strong>Biometrik</strong> — hanya bila pengguna mengaktifkan masuk dengan sidik jari.</li>
    <li><strong>Jangan Ganggu dan penyembunyian jendela melayang</strong> — hanya selama Mode Ujian.</li>
</ul>

<h2>4. Siapa yang dapat mengakses data</h2>
<ul>
    <li>Petugas Sekolah sesuai perannya (wali kelas, guru, pengawas ujian, tata usaha, admin).</li>
    <li>Orang tua/wali, hanya untuk data anaknya.</li>
    <li>Penyedia layanan yang membantu Sekolah dan hanya boleh memakai data untuk layanan itu: penyedia hosting server SIMS, Google Firebase (notifikasi), dan penyedia model AI untuk Asisten AI (Google Gemini dan/atau OpenRouter). Sebagian penyedia dapat memproses data di luar Indonesia.</li>
</ul>
<p>Data tidak dijual dan tidak dibagikan untuk iklan. Data dapat diungkapkan bila diwajibkan oleh hukum.</p>

<h2>5. Keamanan</h2>
<p>Semua komunikasi memakai HTTPS. Akses dibatasi menurut peran. Aplikasi Android mencegah tangkapan layar selama Mode Ujian, tidak mencadangkan datanya ke Google Drive, dan menyimpan token login secara terenkripsi.</p>

<h2>6. Lama penyimpanan</h2>
<ul>
    <li>Data akun dan akademik: selama pengguna terdaftar di Sekolah, lalu diarsipkan sesuai kewajiban administrasi pendidikan.</li>
    <li>Foto dan templat wajah: sampai pengguna tidak lagi terdaftar di Sekolah atau meminta penghapusan.</li>
    <li>Token notifikasi: sampai perangkat dipakai akun lain, token tidak berlaku, atau akun dihapus.</li>
    <li>Cadangan server terhapus otomatis dalam {{ $p['hari_cadangan'] }} hari.</li>
    <li>Data di HP (token sidik jari, ID perangkat ujian): terhapus saat aplikasi dihapus atau datanya dibersihkan.</li>
</ul>

<h2>7. Data anak</h2>
<p>Sebagian besar siswa berusia di bawah 18 tahun. Akun siswa dibuat Sekolah sebagai bagian dari layanan pendidikan yang disetujui orang tua/wali saat pendaftaran. Orang tua/wali dapat meminta akses, koreksi, atau penghapusan data anaknya.</p>

<h2>8. Hak Anda</h2>
<p>Anda dapat meminta akses, koreksi, penghapusan akun atau data tertentu, serta menarik persetujuan (misalnya untuk data wajah). Caranya ada di halaman <a href="{{ route('legal.hapus-data') }}">Permintaan Hapus Data</a>. Permintaan diproses paling lama {{ $p['hari_proses'] }} hari kerja setelah identitas diverifikasi.</p>

<h2>9. Perubahan</h2>
<p>Perubahan kebijakan diumumkan di halaman ini dan, bila penting, melalui pengumuman SIMS.</p>
@endsection
