# Ujian Shell Android (aplikasi ujian SIMS)

Dokumen teknis untuk tim: kontrak antara aplikasi ujian Android (repo `SMPMW-TPI`, `SDMW-TPI`) dan backend `sims_app`, plus cara menguji di lokal. Diperbarui 2026-12-05.

## 1. Prinsip data

- **Satu sumber data: database `sims_app`.** Aplikasi Android tidak punya Room/SQLite untuk data ujian. Soal, jawaban, pelanggaran, dan nilai semuanya lewat endpoint `sims_app`.
- Penyimpanan di HP hanya state ringan (SharedPreferences):

  | File | Isi |
  |---|---|
  | `exam_session` | origin, path halaman kerjakan, pelanggaran tertunda (`reason`, `event` UUID) |
  | `exam_device` | install-id acak perangkat |
  | `exam_quiet` | status Jangan Ganggu dan notifikasi yang ditahan selama ujian |

- Halaman web ujian (`kerjakan.blade.php`) menyimpan antrean jawaban yang **belum terkirim** di `localStorage` (`sims_jawaban_<attempt>`). Isinya dihapus per soal setelah server menerima.

## 2. Alur dan kontrak

1. Siswa login di aplikasi dengan **Mode Ujian** aktif. Lanjutan login dibuka di `ExamBrowserActivity` (WebView terkunci, `FLAG_SECURE`).
   - Mode Ujian hanya tersedia bila origin **HTTPS** (`MainActivity.examShellAvailable`).
2. User-Agent WebView diberi penanda `SIMS-SMP-Exam/1` (SD: `SIMS-SD-Exam/1`).
   - `POST /ujian/{ujian}/mulai` untuk ujian yang hanya menerima aplikasi Android (`wajib_shell_android`, `wajib_kiosk_android`) **ditolak tanpa membuat attempt** bila penanda itu tidak ada: web 302 + error `token`, JSON 403 `aplikasi_ujian_wajib: true`.
   - Penanda bisa dipalsukan. Itu hanya memulai timer milik siswa sendiri; isi soal tetap dijaga Exam Key.
3. Halaman kerjakan tanpa Exam Key sah hanya menampilkan gerbang "Gunakan Aplikasi Ujian SIMS", tanpa isi soal.
4. **Handshake** `POST /ujian/{ujian}/kerjakan/{attempt}/shell`
   - Body: `device_id`, `app_version`, `flavor` (`play`/`kiosk`), `integritas[]` (`root|emulator|adb|developer`).
   - Ditolak 403 bila ada unsur di `config('ujian_shell.tolak_integritas')` (env `UJIAN_SHELL_TOLAK_INTEGRITAS`, default `root,emulator,adb`).
   - Ditolak 426 bila `app_version` di bawah `UJIAN_SHELL_VERSI_MINIMUM`.
   - Berhasil: `{ok, exam_key}` + cookie HttpOnly `sims_ek`.
5. **Exam Key** (`App\Support\ExamKey`): token bertanda tangan server, terikat attempt + perangkat + versi + flavor + kedaluwarsa (durasi attempt + `toleransi_detik`).
   - Dikirim lewat header `X-Sims-Exam-Key` atau cookie `sims_ek`.
   - Endpoint isi ujian tanpa key sah (pada ujian wajib shell) mencatat `bukti_shell_hilang` dan mengunci attempt.
6. Sebelum soal tampil, aplikasi mewajibkan akses **Jangan Ganggu** dan **pin layar** (lock task).
   - Setelah diminta, Android menampilkan kotak sistem "App is pinned / Aplikasi disematkan". Kotak ini tidak terlihat oleh aplikasi, dan pin baru aktif setelah siswa menekan **Mengerti / Got it**. Selama menunggu, aplikasi hanya menampilkan teks yang mengarahkan ke kotak itu, tanpa tombol.
   - Bila pin belum aktif 15 detik setelah diminta, aplikasi menampilkan panduan (tekan kotak sistem, atau nyalakan *Pengaturan > Keamanan > Sematkan aplikasi*) dan tombol **Buka Pengaturan** (`PinPrompt`).
7. **Pelanggaran native** `POST .../keluar-fullscreen` dengan body `tipe` dan `event_id` (UUID, idempoten):

   | Tipe | Pemicu |
   |---|---|
   | `keluar_aplikasi` | aplikasi ditinggalkan |
   | `layar_terbagi` | split screen / PiP |
   | `aplikasi_melayang` | hilang fokus ≥ 1,5 dtk, mis. overlay/asisten. Pengecualian: hilang fokus yang mulai ≤ 3 dtk setelah bilah sistem disembunyikan (konfirmasi "Viewing full screen") dimaafkan sampai fokus kembali, maks 120 dtk dan 3x per arming (`FocusPolicy`) |
   | `pin_dilepas` | lock task lepas |

   - Pelanggaran pertama menang, dan attempt dikunci dalam satu transaksi.
   - Saat offline, laporan disimpan di `exam_session` dan dikirim ulang otomatis begitu terhubung, dengan `event_id` yang sama.
   - Tipe dari detektor web: `keluar_fullscreen`, `ganti_tab`, `layar_berubah`, `blur_jendela`.
8. **Sinkron jawaban** `POST .../sinkron-batch`
   - Body: `jawaban[]` dengan `id_soal`, `dijawab_ms` (epoch ms, **boleh pecahan**; server membulatkan), dan opsi/jawaban.
   - Jawaban yang ditolak validasi tetap di antrean perangkat. Kumpul manual meminta konfirmasi ("Ada Jawaban Belum Terkirim").
9. **Buka kunci** oleh pengawas: `POST /ujian/{ujian}/pemantauan/{attempt}/buka-kunci` (policy `resetLock`).
   - Halaman "Ujian Terkunci" mengecek ulang dirinya tiap 20–30 detik (hanya saat terlihat) dan lanjut otomatis setelah kunci dibuka.
10. **Kumpul** `POST .../kumpul`: pin/lock task dilepas, aplikasi pindah ke hasil.

## 3. Uji lokal (emulator, tanpa produksi)

Karena Mode Ujian butuh HTTPS dan build debug hanya mengizinkan `http://127.0.0.1` (`validateSimsOrigin`), uji lokal memakai TLS uji:

1. **Backend**: `.env` lokal dengan `DB_CONNECTION=sqlite`, `DB_DATABASE="<path absolut>/database/uji-shell.sqlite"` (pakai tanda kutip bila path berspasi), `APP_URL=https://uji-sims.example.com:8443`, `UJIAN_SHELL_TOLAK_INTEGRITAS=root` (emulator/adb diizinkan **hanya lokal**), `DEBUGBAR_ENABLED=false`. Lalu `php artisan migrate`, seed data dummy berawalan `UJI-`, dan jalankan `php artisan serve --host=127.0.0.1 --port=8000`.
2. **CA + sertifikat uji** (openssl): CA lokal, sertifikat server dengan SAN `DNS:uji-sims.example.com`.
   - Jangan pakai IP/`localhost`: WebView menolak dengan `net_error -210` (CERT_NON_UNIQUE_NAME) karena CA dipasang sebagai CA sistem.
3. **Reverse proxy TLS** di `127.0.0.1:8443` ke `:8000` dengan header `X-Forwarded-Proto: https` dan `X-Forwarded-Host`. `trustProxies('*')` sudah aktif di `bootstrap/app.php`.
4. **Emulator** (image Google APIs, `adb root`):
   - Salin CA ke tmpfs di `/system/etc/security/cacerts`, lalu bind-mount ke `/apex/com.android.conscrypt/cacerts` di namespace zygote.
   - Bind-mount `/system/etc/hosts` yang berisi `127.0.0.1 uji-sims.example.com`.
   - `adb reverse tcp:8443 tcp:8443`. Semua mount hilang saat emulator reboot.
   - Pin layar emulator: `adb shell settings put secure lock_to_app_enabled 1`. Akses DND: `adb shell cmd notification allow_dnd id.sch.maitreyawira.smp`.
5. **APK**: `./gradlew assemblePlayDebug -PsimsDebugOrigin=https://uji-sims.example.com:8443`. APK ini hanya untuk uji; jangan dibagikan.
6. Kendali WebView: APK debug mengaktifkan DevTools (`adb forward tcp:9222 localabstract:webview_devtools_remote_<pid>`). Screenshot WebView hitam karena `FLAG_SECURE`; itu benar.

## 4. Uji Safari di simulator iPhone (Xcode)

Untuk memeriksa perilaku web ujian di Mobile Safari tanpa iPhone fisik:

1. **Backend** seperti bagian 3 butir 1, tetapi `APP_URL=https://localhost:8443`. Sertifikat uji sudah memuat SAN `DNS:localhost`, dan simulator memakai jaringan Mac, jadi tidak perlu mengubah `/etc/hosts` (tanpa sudo). Proxy TLS harus meneruskan header `Host` asli sebagai `X-Forwarded-Host`.
2. **Simulator**: `xcrun simctl boot <udid>`, lalu `xcrun simctl keychain <udid> add-root-cert <ca.pem>` untuk memasang CA uji.
3. **Kendali Safari**: `xcrun simctl openurl <udid> https://localhost:8443/login`. Untuk menjalankan JavaScript di tab (isi form, cek DOM), pakai Web Inspector: Safari Mac > Develop > Simulator, atau klien Web Inspector Remote ke socket `com.apple.webinspectord_sim`. `safaridriver` tidak selalu menemukan simulator. Screenshot: `xcrun simctl io <udid> screenshot out.png`.
4. Dialog sistem "Save Password?" muncul setelah login. Tutup dengan `xcrun simctl terminate <udid> com.apple.mobilesafari`, lalu buka ulang URL-nya.
5. **Yang diharapkan** (hasil uji 2026-12-05):
   - ujian `wajib_shell_android` ditolak di mulai tanpa attempt;
   - ujian biasa terhenti di gerbang layar penuh, karena iPhone Safari tidak punya Fullscreen API, dan tercatat `tanpa_layar_penuh`;
   - ujian `wajib_seb_ios` menampilkan halaman "Gunakan Safe Exam Browser".
6. **Batas simulator**: Notification Center, gestur multitasking, kunci layar, asisten/ekstensi AI, dan Safe Exam Browser sungguhan hanya bisa diuji di iPhone fisik.

### Tugas tim web dari uji iOS (selesai 2026-12-05)

- **T11-1**: `POST mulai` menolak `wajib_seb_ios` / `wajib_klien_terkunci` bila klien sah tidak terdeteksi, tanpa membuat attempt. Penanda SEB: suffix UA `SEB/x.y`, atau header `X-SafeExamBrowser-ConfigKeyHash` / `X-SafeExamBrowser-RequestHash`. `wajib_klien_terkunci` menerima shell Android ATAU SEB.
- **T11-2**: ujian `bebas` dari browser iPhone/iPod (UA `iPhone`/`iPod` tanpa penanda SEB/shell) ditolak saat mulai: 403 JSON `layar_penuh_tidak_didukung: true`. iPadOS memakai UA desktop dan tetap boleh.
- **T11-3**: bola "Asisten Sekolah" (`chatFab`) tidak dirender di route `ujian.siswa.gate/start/kerjakan`.
- Penanda UA/header bisa dipalsukan, tetapi itu hanya memulai timer milik siswa sendiri; isi soal ujian wajib-klien tetap dijaga Exam Key. Pengecekan ini hanya membaca header, tanpa query tambahan.

## 5. Test suite backend

`phpunit.xml` memakai `database/testing.sqlite` tetapi tidak menyetel `APP_KEY`. Tanpa `.env`/`.env.testing`, semua test gagal `MissingAppKeyException`. Pilih salah satu:

- Buat `.env.testing` lokal (di-gitignore) dengan `APP_KEY=base64:...` hasil `php artisan key:generate --show`.
- Atau jalankan dengan env proses: `APP_KEY="base64:$(openssl rand -base64 32)" php artisan test --filter=Ujian`.
