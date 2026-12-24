# Dashboard semua peran — rancangan (disetujui FL 23-12-2026)

**Tujuan:** semua peran memakai gaya panel putih yang sama dengan dashboard admin, di HP, tablet, dan laptop.

**Pendekatan:** daftar panel per akun dihitung di `App\Support\DashboardPanel`, isi kalender staf di `App\Support\KehadiranGuru`;
tampilan tetap satu blok per berkas di `resources/views/dashboard/blocks`, jadi "Atur tata letak" (geser/sembunyikan) tetap jalan.

## Panel per peran (setelah kartu sapaan + Menu)
| Peran | Panel |
|---|---|
| Admin | Ringkasan Sekolah, Presensi Guru, Sarpras, Kehadiran Saya*, Analisis Siswa |
| Kepala | Ringkasan Sekolah, Presensi Guru, Kehadiran Saya*, Absensi Siswa Hari Ini, Perlu Ditindaklanjuti, Sarpras, Analisis Siswa |
| Guru, wali kelas, humas, kurikulum, kesiswaan, sarpras | Hari Ini Saya*, Jadwal Mengajar*, Kehadiran Saya*, Kelas Saya (bila wali) |
| Tendik, bendahara, peran lain | Absensi Saya*, Kehadiran Saya* |
| Siswa, orang tua | Hari Ini, Jadwal, Kehadiran, Poin/P3, Papan Peringkat (mode poin) |

\* hanya bila akun punya data guru. Panel khusus peran mengikuti IZIN, bukan peran (pilihan A): Kesiswaan Hari Ini
(manage_absensi / manage_disiplin), Perlu Ditindaklanjuti (manage_agenda), Sarpras (manage_sarpras). Ringkasan Sekolah: kurikulum.

## Aturan
- Modul mati di Pengaturan → bagian/panelnya hilang; hak akses tidak diubah; tanpa migrate.
- Izin sarpras memakai centang `manage_sarpras`, bukan gate `sarpras.dashboard.lihat` (gate itu bawaan hampir semua staf).
- Wali kelas ditentukan relasi `guru->walikelas->kelas`. Tanpa manage_disiplin, tautan pengajuan menuju poin kelasnya (halaman persetujuan 403).
- Kalender staf: hari terlambat kuning + jam masuk; batas dari `waktu_terlambat_guru`. Izin staf ungu.
- Panel piket dihapus dari dashboard; `PiketSyncService::syncHariIni` TETAP dipanggil di DashboardController (satu-satunya pemanggil).
- "Kata Hari Ini" tidak dibuat panel sendiri untuk peran lain: kutipannya sudah ada di kartu sapaan.
