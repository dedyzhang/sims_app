# Klien ujian terkunci: Safe Exam Browser (iPhone/iPad/laptop) dan Aplikasi Ujian SIMS (Android)

Berlaku sejak exam hardening 2026-12-04. Tujuannya: soal hanya tampil di klien yang terkunci dan diverifikasi server.

## Aturan utama (keputusan FL)

- **Ujian tidak bisa dimulai tanpa layar penuh, di kebijakan apa pun.** Jalan pintas "lanjut tanpa layar penuh" sudah dihapus.
  Pengecualian hanya untuk klien terkunci yang diverifikasi server lewat **Exam Key**:
  - Aplikasi Ujian SIMS Android (handshake shell), atau
  - Safe Exam Browser (SEB) dengan Browser Exam Key (BEK) yang disetujui.
- **iPhone wajib SEB untuk semua ujian.** Safari di iPhone tidak punya layar penuh, jadi siswa iPhone/iPad hanya bisa mengerjakan ujian lewat SEB dengan profil dari sekolah.
- Laptop/komputer boleh memakai browser biasa dengan layar penuh pada ujian berkebijakan **Bebas**.

## Kebijakan klien per paket ujian (Paket Ujian → Edit Paket → "Perangkat yang Diizinkan")

Sejak 13-12-2026 kebijakan diatur di **paket ujian** dan berlaku untuk semua ujian di paket itu. Ujian yang tidak masuk paket selalu `bebas`. Kolom lama `ujians.kebijakan_klien` tidak dibaca lagi.

| Kebijakan | Klien yang diterima | Catatan |
|---|---|---|
| `bebas` | Browser layar penuh, Aplikasi Ujian SIMS (play/kiosk), SEB | Default. iPhone tetap harus SEB. |
| `wajib_shell_android` | Aplikasi Ujian SIMS Android (play atau kiosk) | Tanpa Exam Key: gerbang tanpa soal. |
| `wajib_kiosk_android` | Aplikasi Ujian SIMS flavor kiosk (device owner) | Untuk PTS/PAS formal di perangkat sekolah. |
| `wajib_seb_ios` | Safe Exam Browser dengan BEK disetujui | iPhone/iPad/laptop dengan profil SEB sekolah. |
| `wajib_klien_terkunci` | Aplikasi Ujian SIMS (play/kiosk) **atau** SEB dengan BEK disetujui | **Rekomendasi PTS/PAS kelas campuran** (Android + iPhone). Browser biasa ditolak. |

Exam Key terikat ke perangkat aktif attempt: perangkat yang terakhir membuka halaman kerjakan dengan Exam Key-nya. Permintaan isi ujian yang membawa Exam Key milik perangkat lain diperlakukan sebagai klien tidak sah (pelanggaran `bukti_shell_hilang`, ujian dikunci). Perangkat lain yang mengambil alih ujian tetap dicatat sebagai `perangkat_ganda`, dan perangkat lama menerima 409.

Kebijakan **boleh diubah kapan saja, termasuk saat ujian berlangsung** (mis. perangkat bermasalah → langsung pilih `bebas`) dan langsung berlaku. Bila ada siswa sedang mengerjakan, halaman meminta konfirmasi. Memperketat aturan di tengah ujian berarti siswa yang memakai perangkat yang tidak diizinkan akan terkunci (`bukti_shell_hilang`) saat menyimpan jawaban berikutnya dan perlu dibuka pengawas. Setiap perubahan tercatat di log aktivitas (`ujian_paket`, "Ubah perangkat yang diizinkan").

Pilihan **Navigasi Soal** sudah dihapus: siswa selalu bisa kembali ke soal sebelumnya (ujian lama bertanda `satu_arah` ikut bebas).

## Menyiapkan Safe Exam Browser

1. Pasang SEB resmi di perangkat: iPhone/iPad dari App Store, macOS/Windows dari [safeexambrowser.org](https://safeexambrowser.org/download_en.html).
2. Buat profil di SEB Config Tool:
   - **Start URL**: halaman daftar ujian siswa, `https://<alamat-sims>/ujian/saya`.
   - Gunakan jenis profil **Starting an exam**. Aktifkan kios / Assessment Mode (iOS: Automatic Assessment Configuration), matikan perpindahan aplikasi, dan kosongkan aplikasi tambahan yang diizinkan.
   - Lindungi pengaturan dengan **kata sandi administrator**. Atur **Quit/unlock password** yang hanya dipegang pengawas.
   - Pada macOS/iOS pilih **Prefer Modern** agar SEB menyediakan JavaScript API (`SafeExamBrowser.security`). SIMS memakai API ini untuk mengirim bukti BEK.
   - URL filter (jika dipakai): izinkan `https://<alamat-sims>/login`, `/ujian/*`, dan aset SIMS (`/build/*`, `/js/*`).
3. Simpan profil. Buka profil di **setiap platform/versi SEB** yang dipakai, lalu salin **Browser Exam Key** masing-masing.
4. Isi env server: `UJIAN_SEB_BROWSER_EXAM_KEYS=<bek1>,<bek2>` (hex 64 karakter, pisahkan dengan koma/spasi), lalu `php artisan config:cache`.
   Ulangi langkah 3–4 setiap kali profil atau versi SEB berubah, karena BEK ikut berubah.
5. Bagikan file profil `.seb` ke siswa atau pasang di perangkat sekolah.

Cara kerja: di halaman kerjakan, SEB memberi `browserExamKey = SHA-256(URL halaman + BEK)`. Server mencocokkan bukti itu dengan URL halaman kerjakan attempt tersebut (bukti tidak bisa dipakai di attempt lain), lalu menerbitkan Exam Key flavor `seb` sebagai cookie HttpOnly `sims_ek`.

## Aplikasi Ujian SIMS (Android)

- Kode shell portabel ada di paket `id.sch.sims.exam` (proyek SD: `SDMW-TPI/app/src/main/java/id/sch/sims/exam`).
- Flavor `play` untuk HP pribadi (pin layar; siswa bisa melepas pin, dan tindakan itu tercatat sebagai pelanggaran `pin_dilepas`).
  Flavor `kiosk` untuk perangkat sekolah sebagai device owner (lock task penuh).
- Shell menyuntik `window.SimsExamShell {deviceId, appVersion, flavor, integritas}` lewat `WebViewCompat.addDocumentStartJavaScript` (khusus origin SIMS, tanpa `addJavascriptInterface`), lalu melakukan handshake ke `POST /ujian/{ujian}/kerjakan/{attempt}/shell`.
- Cek integritas lokal: root, emulator, dan USB debugging (ADB) menolak handshake. Opsi developer hanya dicatat. Daftarnya diatur lewat env `UJIAN_SHELL_TOLAK_INTEGRITAS` (default `root,emulator,adb`). Cek ini klaim dari sisi klien. Play Integrity (`UJIAN_PLAY_INTEGRITY`) belum aktif karena kredensial Google Cloud belum ada.
- Versi minimum aplikasi: `UJIAN_SHELL_VERSI_MINIMUM` (versionCode).

### Provisioning perangkat kiosk (dilakukan admin sekolah, butuh persetujuan terpisah)

Perangkat harus baru di-reset, tanpa akun Google:

```
adb install app-kiosk-release.apk
adb shell dpm set-device-owner id.sch.maitreyawira.sd.kiosk/id.sch.sims.exam.ExamDeviceAdminReceiver
```

Kode keluar pengawas (opsional) hanya ditanam sebagai hash. Build dengan
`./gradlew assembleKioskRelease -PkioskExitPinSha256=$(printf '%s' '<kode>' | shasum -a 256 | cut -d' ' -f1)`.
Simpan kode asli di luar repo. Tombol "Keluar (kode pengawas)" hanya muncul saat ujian tidak sedang berjalan.

## Uji sebelum dipakai di kelas

Uji dengan akun dummy di staging pada setiap jenis perangkat:
- Pindah aplikasi, buka split screen, lepas pin, lalu pastikan ujian terkunci dan pengawas melihat pelanggarannya.
- Matikan jaringan lalu langgar aturan. Pastikan laporan terkirim setelah jaringan kembali.
- Pastikan SEB iPhone menerima soal setelah verifikasi, dan Safari biasa di iPhone tidak bisa memulai ujian.

Referensi: [Integrasi SEB](https://safeexambrowser.org/developer/seb-integration.html) · [Browser Exam Key & JS API](https://safeexambrowser.org/developer/seb-config-key.html) · [Android lock task](https://developer.android.com/work/dpc/dedicated-devices/lock-task-mode).
