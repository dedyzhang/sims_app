# Panel Ringkas: angka dashboard admin di HP (tanpa kartu)

Status: disetujui FL 21 Des ("pakai panel ringkas saja") dari contoh tampilan opsi 2.

## Maksud
Di HP, 12 kartu angka dashboard admin/kepala (Ringkasan, Presensi Guru, Sarpras) terlihat berantakan:
tiga gaya kartu, tinggi beda-beda. FL tidak mau bentuk kartu. Ganti di HP dengan 3 panel putih
(gaya sama dengan panel Menu) tanpa mengurangi informasi.

## Sasaran
- HP (< lg) admin/superadmin/kepala, tepat setelah panel Menu:
  1. **Ringkasan Sekolah** — judul + "Semester Aktif: Semester N · tahun"; baris 3 kolom Guru | Kelas | Siswa
     dengan gambar bertema yang sudah ada (buku-bohlam, gedung, topi toga).
  2. **Presensi Guru Hari Ini** — seluruh panel menuju halaman presensi guru. Angka besar hadir "/ total"
     + "guru sudah presensi"; bilah warna (hijau tepat waktu, oranye terlambat, merah izin/sakit/alpa,
     abu belum); rincian Terlambat (melewati jam X), Izin/Sakit/Alpa (n izin • n sakit • n alpa), Belum Presensi.
  3. **Sarana & Prasarana** — 2×2 dipisah garis tipis, tiap sel menuju halamannya: Total Aset (unit + Rp),
     Kerusakan Terbuka (+ tanda merah jumlah darurat), Peminjaman Aktif (n menunggu approval),
     Pengadaan Pending (n sudah disetujui). Hanya bila pengguna berizin sarpras.
- Blok yang disembunyikan lewat "Atur tata letak" tidak tampil di panel; panel kosong tidak dirender.
- 12 kartu lama tetap ada di laptop dan tetap bisa digeser/disembunyikan. Di HP disembunyikan,
  kecuali saat mode "Atur tata letak" (kartu muncul untuk diatur, panel ringkas disembunyikan).

## Non-sasaran
- Laptop tidak berubah. Peran lain (guru/siswa/ortu dst.) tidak berubah.
- Tidak ada kolom/migrasi baru, tidak ada query tambahan (pakai data yang sudah dikirim controller).

## Pendekatan (dipilih FL dari contoh tampilan)
- Kartu seragam ringkas (A) / kartu bergambar besar (B): ditolak, FL tidak mau bentuk kartu.
- Daftar per kelompok (1): rapi tapi paling panjang (± 900 px).
- **Panel ringkas (2): dipilih** — paling pendek (± 560 px), kondisi presensi terbaca sekilas.

## Diserahkan ke pembuat
Nama file/kelas CSS, warna mode gelap, jarak persis. Konsekuensi yang sudah disampaikan ke FL:
urutan di HP tetap (Ringkasan → Presensi → Sarpras); urutan hasil geser hanya berlaku di laptop.

## Perluasan ke laptop (21 Des, FL: "untuk di tampilan laptop juga di redesign seperti di tampilan mobile")
Ini menggantikan butir "Laptop tidak berubah" dan "12 kartu lama tetap ada di laptop" di atas.
- Panel ringkas kini tampil di semua lebar layar (`dashboard/ringkas-angka.blade.php`, penanda `data-ringkas-angka`).
  12 kartu ditandai `.dash-ringkas-kartu` dan disembunyikan di semua lebar, kecuali saat "Atur tata letak".
- Susunan: HP bertumpuk; lg (≥ 1024 px) 2 kolom (Ringkasan | Presensi) dengan Sarpras selebar penuh, 4 kotak
  sebaris (container query ≥ 560 px); xl (≥ 1280 px) 3 panel berjajar dengan lebar 4 : 5 : 5 supaya Presensi
  dan Sarpras tidak sesak. Kalau hanya 2 panel tersisa: 2 kolom; 1 panel: selebar penuh.
- Urutan geser kartu-kartu angka tidak lagi berpengaruh di laptop (urutan panel tetap).
- Menyembunyikan/menampilkan kartu angka di "Atur tata letak" memuat ulang halaman setelah disimpan
  (`ringkasBlocks` di `dashLayout()`), supaya panel yang dirender server ikut berubah — berlaku juga di HP.
- Bilah presensi: kategori yang kartunya disembunyikan tidak diwarnai (terlambat dilebur ke hijau,
  izin/sakit/alpa & belum jadi ruang kosong) agar proporsi terhadap total guru tetap benar.

## Menu menggantikan Tautan Cepat + panel Analisis Siswa (21 Des, FL memilih "pilihan A")
Permintaan FL: Tautan Cepat ditukar panel Menu (7 favorit), di bawahnya analisis jumlah siswa bergaya panel
ringkas yang juga memuat sebaran siswa per kelas; Ketidakhadiran Guru & Tugas dihilangkan; rapi di HP, tablet, laptop.
- **Pendekatan:** A (satu panel, kelas dikelompokkan per tingkat) dipilih; B (dua panel, grafik batang per kelas,
  di HP jadi daftar) ditolak.
- Panel Menu (`dashboard/menu-hp`, `menuHpLaptop`) tampil juga di laptop khusus dashboard admin/superadmin/kepala.
  Panel selebar ≥ 600 px: 8 ikon sebaris (berlaku untuk semua peran di tablet). Dialog "Cara tampil" & folder di
  tengah layar pada laptop. Di laptop "Lainnya" membentangkan semua menu di panel + tombol "Lebih sedikit"
  (keputusan pembuat; di HP tetap membuka ☰).
- Blok `quicklinks` tidak dirender lagi (file blok dihapus); nama tetap di `DASHBOARD_BLOCKS` agar halaman lama
  yang masih terbuka tidak ditolak saat menyimpan tata letak.
- `dashboard/analisis-siswa.blade.php` (`data-analisis-siswa`): total + bilah L/P + legenda; per tingkat jumlah +
  bilah gradien; kelas di bawah tingkatnya dengan bilah L/P (panjang relatif terhadap kelas terbesar) dan jumlah;
  tombol Tambah Siswa/Tambah Guru/Set Kelas. Data dari `$kelasStats` (tanpa query tambahan).
  Susunan menurut LEBAR PANEL (container query): ≥ 700 px komposisi kiri 230 px + rincian kanan; rincian ≥ 450 px
  tingkat berjajar (kolom ≥ 140 px, membungkus bila tingkat banyak); sempit: bertumpuk, kelas 2 per baris.
- `recent_komposisi`, `recent_tingkat`, `sebaran` ikut ditandai `.dash-ringkas-kartu` (hanya muncul saat Atur tata
  letak; ubah tampil = muat ulang). Bagian panel mengikuti blok: komposisi (+ tombol), angka tingkat, daftar kelas.
  Ketiganya disembunyikan = panel tidak dirender. Tanpa kelas: "Belum ada data kelas".
- Blok `piket_guru_tidak_hadir` dikeluarkan dari dashboard admin/kepala (tetap untuk guru piket); controller tidak
  lagi mengambil daftarnya untuk admin/kepala (sinkron piket tetap jalan).
