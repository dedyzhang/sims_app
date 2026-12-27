# Perangkat Ajar Online

Status: disetujui FL 24-12-2026. Acuan format: `APLIKASI 2627.xlsx`.

## Tujuan
Guru menyusun perangkat ajar langsung di aplikasi. Data diisi sekali; dokumen lain tersusun darinya. Proses pengisian tidak boleh membingungkan.

## Alur guru (4 langkah)
1. Materi dan tujuan (materi, lalu TP + elemen + JP di bawahnya).
2. Kriteria penilaian (KKTP): satu TP terbuka, empat tingkat.
3. Soal dan kisi-kisi: ambil dari Ujian/Bank Soal; nomor, bentuk, kunci terisi; TP, indikator, level dilengkapi guru atau AI (isian guru tidak ditimpa, saran AI ditandai).
4. Periksa dan ajukan.

Dibuat otomatis, tidak wajib diisi: identitas, minggu efektif, ATP, Prota, Prosem (Prosem boleh diubah).

Perubahan FL 27 Des 2026: tidak ada penilaian formatif di Prota dan Prosem. Tiap materi punya baris judul, tujuan-tujuannya, lalu penilaian sumatif di akhir materi. Jam sumatif disimpan di `jp_penilaian` per uuid materi (bawaan 2 JP).

CP bawaan (27 Des 2026) memakai teks resmi 046/H/KR/2025 dan 020/2026. Seni Budaya memilih cabang, Agama memilih agama, saat mulai atau di Identitas dan CP. Mapel di luar daftar resmi mulai tanpa elemen dan diisi gurunya. Rincian: `docs/perbandingan-cp-fase-d.md`. Fase A-F terisi otomatis sesuai kelas, tanpa tombol.

Langkah 3 (27 Des 2026): satu kisi-kisi untuk satu penilaian, berupa daftar soal yang dibaca; isian lewat jendela dengan tiga pertanyaan (tujuan, indikator, level). Soal disalin dari ujian milik guru itu sendiri (pilih mata pelajaran dulu; semua mapel dan tingkat; Kurikulum/admin dan rekan sekelas tidak melihat ujian guru lain), bank soal mapel itu, atau ditulis sendiri; diambil ulang = isi soal diperbarui, isian guru tetap. Kelengkapan perangkat = sepertiga tujuan, sepertiga kriteria, sepertiga kisi-kisi. AI hanya mengirim mapel, CP, TP, dan teks soal.

Tiap langkah menampilkan apa yang masih kurang dan satu tombol "Lanjut".

## Aturan
- Satu perangkat per guru + mapel + tingkat + tahun pelajaran.
- Minggu Senin-Jumat masuk ke bulan tempat hari Rabunya; efektif bila >= 3 hari belajar. Cocok dengan Excel kelas 7-8 (19 dan 17 minggu).
- Status: draf -> diajukan -> disahkan / revisi (dengan catatan). Disahkan = terkunci.
- Yang mengesahkan: Kurikulum (izin `sahkan_perangkat`). Perangkat milik sendiri disahkan Kurikulum lain atau kepala sekolah.
- TTD guru (`gurus.tanda_tangan`) dan kepala (Setting `ttd_kepala_sekolah`) tercetak bila sudah diunggah. TTD kepala baru muncul setelah disahkan.
- Unggah PDF yang lama tetap ada.

## Pendekatan
- Dipilih: tabel terstruktur baru. Lebih banyak pekerjaan, tetapi satu perubahan TP langsung sampai ke semua dokumen.
- Ditolak: memperluas alat AI TP/ATP dan Prosem yang ada; datanya teks bebas sehingga sulit disunting per baris.
- Ditolak: mengisi templat Excel di aplikasi; tetap mengetik ulang.

## Tahap
1. Kalender pendidikan, tabel, izin. 2. Langkah 1-2 + dokumen otomatis. 3. Kisi-kisi dan soal + AI. 4. Cetak PDF/Word/Excel. 5. Pengajuan dan pengesahan.

## Singkatan kode TP (27 Desember 2026)

Kode TP = singkatan elemen, tingkat, nomor urut (MB.7.1). Singkatan bisa diganti guru per elemen di Identitas dan CP: disimpan sebagai `kode` di JSON `cp` (tanpa migrasi), 1 sampai 6 huruf/angka, tidak boleh kembar. Kosong = otomatis, dan yang otomatis menghindari singkatan pilihan guru. Berlaku di semua halaman dan cetakan karena semuanya memakai `PerangkatHitung::kode()`.

## Cetak (tahap 4, 27 Desember 2026)

- Satu isi (`PerangkatCetak`) dipakai `PerangkatPdf`, `PerangkatDocx`, dan `PerangkatExcel`, jadi ketiga berkas selalu sama isinya. Rute `susun.cetak`: `?dok[]=` lembar yang dipilih, `?k=` satu kisi-kisi. Hanya pemilik perangkat; tanpa migrasi.
- CP dan TP, Alur TP, dan KKTP ditandatangani guru saja; lembar lain guru dan kepala. Tanda tangan kepala hanya bila status `disahkan`.
- Cap sekolah (Setting `cap_sekolah`, sama dengan rapor) menimpa sisi kiri tanda tangan kepala, juga hanya bila `disahkan`. Keduanya digabung menjadi satu gambar tembus pandang oleh `IsiHtml::capDanTtd()`.
- Logo sampul: Setting `logo_sampul_perangkat` (Pengaturan, Kop Surat), bila kosong memakai Logo Kanan kop.
- Excel: lembar yang isinya 0,8 sampai 1,35 halaman dimuat satu halaman; tanpa itu Excel bisa salah menghitung halaman dan lembar terakhir tidak ikut tercetak.
- Berkas Perangkat Guru (`perangkat.index`): semua guru dengan persentase perangkat yang disahkan (disahkan dibagi mapel+tingkat yang diajar), dibuka per guru lalu per pelajaran, untuk semua yang berizin `manage_perangkat`; 6 query tetap berapa pun gurunya, dijaga tes; tahun lalu hanya yang disahkan; berkas PDF unggahan pindah ke `?tampil=unggahan`. `dari=berkas` di `susun.edit` menentukan tombol kembali.
- RPM Digital (`rpm.index`) hanya berisi RPM milik sendiri untuk semua peran (keputusan FL 27-12-2026). Izin membuka satu RPM guru lain (`RpmDigitalPolicy::view`: admin, kepala, kurikulum) tidak berubah, tetapi tidak ada daftarnya.
- Beban server: tidak ada polling. Halaman baca tidak boleh punya query ganda atau query yang ikut jumlah data (`PerangkatKisiTest::test_halaman_tidak_punya_query_ganda_dan_tidak_ikut_jumlah_data`). Baca ulang saat menyimpan disengaja: baris dikunci dulu, lalu hasilnya dibaca lagi. Simpan otomatis yang gagal diulang dengan jeda 8, 16, 32, lalu 60 detik.
- Giliran AI (`App\Support\GiliranAi`, disetujui FL 27-12-2026): satu permintaan per guru dan paling banyak `AI_MAX_CONCURRENT` (15) sekaligus, lewat kunci cache tanpa tabel. Satu permintaan paling lama `AI_TOTAL_TIMEOUT` (120 detik) termasuk model cadangan. Bila penuh atau gagal, server menjawab dan jendela menampilkan "Coba lagi" dan "Tutup"; AI tidak pernah mulai atau mengulang sendiri, harus guru yang menekan (keputusan FL). Menu Asisten Guru belum ikut dibatasi.
- Bantuan AI di jendela Tambah tujuan (`susun.ai.usul`): 3 pilihan tujuan, elemen, dan JP untuk satu materi. Tidak menyimpan apa pun; elemen, JP, dan tulisan guru tidak ditimpa tanpa klik.
- Tabel berwarna di PDF, Word, dan Excel (`PerangkatCetak`, kunci sel `f` latar, `w` huruf; `garis` warna garis tabel). Artinya tetap: satu elemen satu warna di semua lembar, semester ganjil biru dan genap hijau toska, sumatif kuning, minggu tidak efektif abu-abu, tingkat KKTP merah-jingga-hijau-biru. RPM tidak ikut berwarna.
- PDF tidak memuat huruf Mandarin, Arab, dan sejenisnya; guru diarahkan memakai Word. Rumus tampil sebagai gambar di PDF, sebagai teks LaTeX di Word dan Excel.
- Belum ada: lembar Visi Misi (datanya belum disimpan di aplikasi).

## Tahap 5: pengajuan dan pengesahan (27-12-2026, tanpa migrasi)

- Status: draf → diajukan → disahkan, atau kembali ke revisi dengan catatan. Aturan siapa boleh apa ada di `PerangkatOnline` (`bolehDilihat`, `bolehDisahkan`), alurnya di `PerangkatPengesahanController`.
- Draf dan revisi hanya terlihat gurunya. Setelah diajukan, Kurikulum (izin `sahkan_perangkat`), admin, dan kepala sekolah bisa membuka dan mencetak, termasuk lembar soal. Kepala hanya melihat, kecuali perangkat milik Kurikulum. Tidak ada yang mengesahkan miliknya sendiri.
- Peran dengan izin `manage_perangkat` saja (disetujui FL 27-12): daftar Berkas Perangkat Guru, lalu melihat dan mencetak perangkat yang sudah `disahkan`. Kisi-kisi, soal, dan pengesahan tetap tertutup (`$pantau` di `PerangkatOnlineController::edit`).
- Pemeriksa mendapat daftar "Lihat PDF" di kartu pemeriksaan (`status.blade.php`): "Lihat semua" (gabungan), satu tombol per lembar, dan per kisi-kisi (kisi-kisi, lembar soal). Dibuka dalam jendela yang sama dengan jawaban siswa di Ruang Kelas (`classroom/partials/file_preview_modal`, permintaan FL 27-12) lewat `susun.cetak` dengan `?lihat=1` (hanya PDF, `inline`); tanpa itu tetap diunduh. Izinnya sama dengan mencetak. Jendelanya hanya menggambar halaman di sekitar layar, digambar ulang sesuai perbesaran (paling besar 12 juta piksel per halaman), jadi PDF panjang tetap tajam tanpa memenuhi memori.
- Syarat mengajukan: materi dan tujuan lengkap. Kriteria dan kisi-kisi yang belum lengkap hanya diperingatkan.
- Guru bisa menarik pengajuan selama belum diperiksa. Keputusan membawa `versi` (waktu pengajuan), jadi ajuan yang sudah ditarik dan diubah tidak ikut tersahkan. Semua penulisan memeriksa ulang status di dalam kunci baris.
- Saat disahkan, `arsip` menyimpan minggu efektif, KKTP, nama dan tanda tangan kepala, serta nama pengesah. Perubahan kalender, KKTP, atau kepala sekolah sesudahnya tidak mengubah dokumen itu. Dibuka kembali = arsip dihapus dan mengikuti data terbaru.
- Halaman `/pengesahan-perangkat` (menu Pengesahan Perangkat). Kelompok "Belum diajukan" hanya menampilkan nama guru, mapel, dan kelas.
- Pemberitahuan: `PerangkatAjarNotification` (lonceng dan push).

## Soal dan kisi-kisi diajukan terpisah (27-12-2026, disetujui FL)

- Perangkat ajar diajukan tanpa kisi-kisi. Tiap kisi-kisi beserta lembar soalnya punya status sendiri di `perangkat_kisi` (`draf`, `diajukan`, `revisi`, `disahkan`; migrasi `2026_12_27_100000`).
- Kisi-kisi bisa disusun kapan saja, juga saat perangkatnya terkunci. Bisa diajukan bila perangkatnya `disahkan`, semua soalnya lengkap, dan saran AI-nya sudah diperiksa guru. Syarat yang sama dicek lagi saat disahkan.
- Pemeriksa hanya melihat kisi-kisi `diajukan` dan `disahkan`: di daftar, halaman, dan cetakan. Yang berhak mengesahkan sama dengan perangkat (`PerangkatOnline::bolehDisahkan`).
- Satu alur untuk keduanya di `PerangkatPengesahanController` (`?PerangkatKisi $kisi`), urutan kunci selalu perangkat lalu kisi-kisi.
- Saat disahkan, tujuan, materi, CP, kode, kepala sekolah, dan pengesah dibekukan di `arsip`. Baca lewat `PerangkatKisi::isiSoal()` dan `teksCp()`, jangan langsung dari relasi `soal.tp`.
- Bila perangkatnya dibuka kembali, kisi-kisi yang sudah disahkan tetap berlaku. Pemeriksa membukanya di halaman tanpa menu perangkat (`hanyaKisi`).
- TTD dan cap kepala di lembar kisi-kisi dan soal mengikuti pengesahan kisi-kisinya. Tanggalnya tanggal pengesahan kisi-kisi, bukan isian "tempat, tanggal" perangkat.
- Persentase kelengkapan di daftar guru hanya menghitung perangkatnya.

## RPM Digital per materi (27-12-2026, disetujui FL)

- Satu materi = satu RPM (`rpm_digitals.id_materi` unik; migrasi `2026_12_27_110000`). Bisa dibuat saat perangkat masih draf dan tidak ikut pengesahan. Hanya pemilik perangkat yang membuat dan mengubah; Kurikulum dan kepala melihat.
- Isi disimpan di `rpm_digitals.susunan` (`RpmSusun`): `sumber` (tujuan, CP, JP, KKTP, sumatif) disalin apa adanya dari perangkat, tidak pernah ditulis AI. Guru atau AI mengisi `persiapan`, `pertemuan`, dan `asesmen`.
- JP tujuan dibagi berurutan ke pertemuan (`RpmSusun::bagi`; pratinjau yang sama ada di `rpm/modal-atur.blade.php`, ubah keduanya bersama). Mengatur ulang memindahkan kegiatan mengikuti tujuannya; bila ada kegiatan berisi yang akan hilang, server menjawab 422 `hilang` sampai guru setuju (`yakin`).
- Perubahan perangkat sesudahnya hanya diberitahukan (`RpmSusun::beda`); guru yang memperbarui. Materi dihapus = RPM tetap bisa dibuka, diubah, dan dicetak.
- AI mengisi bagian kosong, 3 pertemuan per permintaan. Usulan untuk satu pertemuan hanya masuk ke isian, tersimpan setelah guru menekan Simpan. Penulisan membawa `versi`; halaman basi dijawab 409.
- Cetak PDF dan Word lewat `RpmCetak`, mengikuti format sekolah "Perencanaan Pembelajaran Mendalam" (contoh FL: RPM ING 7.pdf): kop, satu tabel empat kelompok (Identifikasi, Desain, Pengalaman Belajar per pertemuan, Asesmen), lampiran rubrik dari KKTP. Lampiran 1 soal asesmen awal, 2 rubrik, 3 soal asesmen akhir; yang kosong dilewati dan nomornya menyesuaikan.
- Lampiran soal (`susunan.lampiran`, tanpa migrasi) berupa teks bebas: diketik guru atau diusulkan AI (`RpmPerangkatController::soal`, pilihan ganda atau uraian, 3-15 soal). Usulan AI tidak disimpan sebelum guru menekan Simpan; soal cacat dibuang dan urutan pilihan diacak server.
- Lampiran berkas (`susunan.berkas`, tanpa migrasi): PDF/JPG/PNG, paling banyak 5 berkas, 8 MB, dan 30 halaman per PDF. Disimpan di disk tertutup `rpm-lampiran/{rpm}`, dibuka lewat izin RPM-nya, ikut terhapus bersama RPM. `RapikanPdf` menulis ulang PDF unggahan agar bisa digabung `GabungPdf`. Di Word, PDF hanya disebutkan; gambar tercetak penuh.
- Semua permintaan AI di Perangkat Ajar, kisi-kisi, dan RPM memakai `spTungguAi()` (`perangkat-online/alat.blade.php`): jendela tunggu menutup halaman dan menahan muat ulang sampai `tutup()`. Pesan yang harus muncul setelah halaman dimuat ulang memakai `spPesanNanti()`.
- Satu model AI ditunggu paling lama 60 detik (`ai.switch_timeout`), lalu pindah ke model cadangan (opsi `switch_on_timeout` di `GeminiService`). Asisten Guru tidak memakai opsi ini. Belum ada batas total.
- Tanda tangan guru, kepala sekolah, dan cap di RPM tercetak otomatis tanpa pengesahan (`PerangkatCetak::ttdOtomatis`, permintaan FL 27-12), berbeda dengan perangkat dan kisi-kisi yang menunggu disahkan.
- RPM cara lama (topik, PDF, Asisten Guru) tetap ada di "Buat dengan cara lain".
