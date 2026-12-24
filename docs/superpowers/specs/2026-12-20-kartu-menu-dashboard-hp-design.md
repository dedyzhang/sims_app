# Menu Bergambar di Dashboard HP — Rancangan (v2)

Tanggal: 20–21 Desember 2026 · Status: v2 disetujui pengguna 21 Des ("setuju dan jalankan", termasuk migrasi); bagian Gambar diubah 21 Des atas pilihan pengguna. v1 (6 kartu tetap per peran) **diganti seluruhnya** oleh dokumen ini.

## Tujuan dan alasan
Di HP, siswa, guru, orang tua, dan staf harus membuka ☰ untuk mencari menu. Dashboard HP diberi panel "Menu" bergambar yang bisa menjangkau **semua** menu milik orang itu, dengan cara tampil yang **dipilih sendiri oleh pengguna**. Pola awal terinspirasi "Topik Populer" (Ruang GTK), tetapi gambar dan isi milik SIMS sendiri.

## Keputusan pengguna (urut)
1. Kartu menu di atas, blok info (jadwal, absensi, dll.) di bawah.
2. Bagian atas yang sudah ada **wajib tetap**: tanggal-jam, pilihan tema, kartu sapaan (chip, salam, kutipan, gambar sekolah).
3. Gambar sekolah di kartu sapaan versi HP dipusatkan (`object-position: center`).
4. Grid **4 kolom**, kartu kecil (bukan kartu besar 2 kolom).
5. Semua menu bisa tampil, dengan 3 cara: **Folder per grup**, **7 Favorit + Lainnya**, **Semua ikon**. Pengguna memilih sendiri (pilihan "b": pilih cara tampil + pilih 7 menu sendiri lewat ⭐ Favorit ☰).
6. Pakai **gambar menu per tema yang sudah ada** di aplikasi (gambar ikon menu ☰), ikut berganti dengan tema dashboard (dipilih pengguna 21 Des, menggantikan rencana ilustrasi flat baru).
7. Gaya latar: **satu panel putih** berisi semua menu, tanpa kotak per menu.

## Sasaran
- Panel "Menu" di bawah kartu sapaan, hanya di layar < `lg` (1024 px).
- Isi = daftar menu ☰ milik orang itu (sama persis dengan ☰, termasuk modul mati/hak akses).
- Tombol "Atur" untuk memilih cara tampil; pilihan tersimpan di akun.
- Gambar menu = gambar ikon ☰ untuk tema dashboard yang sedang dipakai.

## Bukan sasaran
- Tampilan laptop tidak berubah.
- Tidak ada halaman pengaturan baru selain lembar "Atur" kecil; tidak ada geser-urutkan ikon.
- Favorit tetap disimpan per HP/browser seperti sekarang (tidak dipindah ke akun).
- Menu ☰ tidak diubah.

## Anti-sasaran (gagal walau "jalan")
- Ada ikon yang membuka halaman 403/404, atau ikon untuk menu yang tidak ada di ☰ orang itu.
- Bagian atas hilang/bergeser.
- Dashboard bertambah query atau terasa lambat; panel berkedip kosong lama saat dibuka.
- Gambar meniru aset Ruang GTK/produk lain.
- Tulisan sulit dibaca di motif/wallpaper apa pun atau di mode gelap.

## Tampilan
**Urutan di HP:** tanggal-jam & tema → kartu sapaan → **panel Menu (baru)** → blok info yang sudah ada (tetap bisa diatur urut/sembunyi).

**Panel Menu:** satu panel putih (gelap di mode gelap), judul "Menu" + tombol kecil "Atur". Isi grid 4 kolom: tiap menu = ilustrasi ±46 px + judul 10 px tebal maks. 2 baris, tanpa kotak per menu.

**Tiga cara tampil:**

| Cara | Isi |
|---|---|
| Folder per grup | Satu ikon per grup ☰ (Akademik, Agenda, Poin & Aturan, Ujian, …). Ikon folder = kotak lembut berwarna tema berisi 4 gambar mini + label "N menu". Ketuk → panel folder terbuka di atas layar (latar gelap), ketuk luar untuk menutup. Grup berisi 1 menu dan menu tanpa grup (Pengumuman, Forum, Kartu ID, Tagihan SPP, …) tampil sebagai ikon biasa. |
| 7 Favorit + Lainnya (**bawaan**) | 7 menu pertama yang diberi ⭐ di ☰. Bila favorit < 7, sisa diisi daftar bawaan per peran, lalu menu ☰ berikutnya. Ikon ke-8 "Lainnya" membuka ☰. |
| Semua ikon | Semua menu berjajar 4 per baris, urutan sama dengan ☰. |

**Lembar "Atur":** muncul dari bawah layar, 3 pilihan berupa tombol (bukan checkbox tersembunyi). Di bawahnya petunjuk: "Pilih 7 menu favorit dengan menandai ⭐ di menu ☰" + tombol membuka ☰.

**Tidak ditampilkan di panel:** Dashboard, Info Pembaruan, Panduan Visual, Saran & Masukan, Personalisasi, Unduh Aplikasi. Panel tidak tampil bila menu < 2, atau bila Mode Ujian aktif untuk siswa.

**Lain-lain:** blok "Tautan Cepat" admin disembunyikan di HP (tetap di laptop).

## Gambar
- Memakai 5 set gambar menu yang sudah ada (`public/images/sidebar/{windows11,macos,fluent,macos-minimal,bento}.svg`), satu per tema dashboard (Kelas Cerah, Ruang Kreatif, Studio Fokus, Taman Literasi, Perpustakaan Hangat). Gambar dipilih dari nama ikon menu ☰; seluruh ikon menu sudah tersedia di kelima set.
- Ganti tema dashboard → gambar panel ikut berganti tanpa muat ulang, sama seperti ☰.
- Warna garis per tema mengikuti warna ikon ☰ (dengan versi mode gelap). Kelas Cerah tetap berwarna-warni.
- Folder = kotak lembut berisi 4 gambar mini dari set yang sama. Ikon "Lainnya" memakai gambar yang sudah ada di set (mis. `sliders-horizontal`).
- Tidak ada gambar baru; tidak ada aset pihak lain.

## Cara membangun (pendekatan)
Isi panel dibaca dari daftar menu yang **sudah dibuat ☰ di setiap halaman** (berisi rute, nama, ikon, grup, URL untuk orang itu) dan sudah dikirim ke browser. Panel digambar di browser dari daftar itu.

| Pendekatan | Untung/rugi | Status |
|---|---|---|
| A. Baca daftar menu ☰ yang sudah ada | Selalu sama dengan ☰, aturan akses tidak ditulis dua kali, nol query tambahan. Panel digambar setelah halaman dimuat (data sudah ada di halaman, jadi instan). | **Dipilih** |
| B. Katalog kartu sendiri + cek akses (rencana v1) | Cocok untuk 6 kartu tetap; untuk "semua menu" berarti menyalin aturan ±100 menu — rawan beda dengan ☰. | Ditolak |
| C. Pindahkan penyusunan menu ☰ ke tempat bersama di server | Bisa digambar di server, tapi membongkar ±300 baris kode ☰ yang dipakai semua halaman. | Ditolak |

**Penyimpanan pilihan cara tampil:** kolom baru `menu_tampilan` (nilai `folder` / `favorit` / `semua`, kosong = `favorit`) di tabel preferensi pengguna → **butuh 1 migrasi kecil (perlu persetujuan FL)**. Disimpan lewat permintaan kecil seperti penyimpan tema dashboard yang sudah ada. Alternatif tanpa migrasi: simpan per HP (seperti Favorit) — tidak ikut pindah HP.

## Daftar bawaan 7 menu per peran (bila favorit kurang)
Diambil berurutan, hanya yang ada di ☰ orang itu.
- Siswa: Absen QR, Ujian Saya, Nilai Saya, Ruang Kelas, Poin/P3 Saya, Arena Belajar, Tagihan SPP, Pengumuman
- Orang tua: Nilai Saya, Poin/P3 Saya, Tagihan SPP, Pengumuman, Pemanggilan Saya, Pantau Lokasi, Forum Diskusi
- Guru/Humas/Wali kelas: Absensi, Jadwal Mengajar, Agenda Guru, Buku Guru, Data Siswa Kelas, Ruang Kelas, Ajukan Poin/P3, Pengumuman
- Kurikulum: Absensi, Agenda Guru, Jadwal Pelajaran, Rekap Nilai, Rekap Agenda, Buku Guru, Pengumuman
- Kesiswaan: Absensi, Agenda Guru, Poin/P3 Siswa, Pengajuan Poin/P3, Pemanggilan Ortu/Siswa, Absensi Siswa, Pengumuman
- Sarpras: Absensi, Inventaris, Peminjaman, Kerusakan & Perawatan, Ruangan & Denah, Agenda Guru, Pengumuman
- Kepala: Data Siswa, Data Guru, Absensi Siswa, Presensi Guru, Rekap Agenda, Laporan & Administrasi, Rekap Nilai
- Admin: Data Siswa, Data Guru, Absensi Siswa, Presensi Guru, Jadwal Pelajaran, Kalender Absensi, Pengaturan
- Tendik/Bendahara: Absensi, Pembayaran SPP, Peminjaman, Lapor Kerusakan, Pengumuman, Kartu ID, Forum Diskusi

Catatan: siswa/ortu tidak punya halaman Jadwal Pelajaran di ☰ (halaman itu editor admin), jadi tidak ada di daftar mereka.

## Diserahkan ke pembuat
Ukuran/jarak persis, warna mode gelap, nama file dan fungsi.

## Pengujian
- Panel hanya memuat menu yang ada di ☰ orang itu (modul mati → hilang); pengecualian (Dashboard, Panduan, dll.) tidak tampil.
- Tiga cara tampil: isi dan urutan benar; favorit < 7 diisi bawaan; folder berisi 1 menu jadi ikon biasa.
- Simpan "Atur" → tersimpan di akun, tetap setelah muat ulang; nilai tak dikenal ditolak.
- Mode Ujian siswa → panel tidak tampil; menu < 2 → tidak tampil.
- Bagian atas tetap; gambar sekolah HP terpusat; Tautan Cepat admin hanya di laptop.
- Query dashboard tidak bertambah.
- Cek browser 360 px dan 320 px, mode gelap, motif latar, ganti warna tema.

## Keputusan pembuat saat implementasi (21 Des)
- Bila total menu ≤ 8, mode Favorit menampilkan semuanya tanpa ikon "Lainnya".
- Akhiran " · Grup" dari ☰ dibuang di panel, kecuali dua menu yang tampil bersamaan bernama sama.
- Panel folder & lembar "Atur" tanpa animasi pudar (buka-tutup langsung), di lapisan z-index 9995 (di atas tombol AI 9992, di bawah toast 9999).
- Siswa saat Mode Ujian: panel tidak dirender di server (dashboard siswa memang dialihkan ke Ujian Saya).
- Kolom `menu_tampilan` tidak ikut "Reset tampilan".
