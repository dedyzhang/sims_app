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
   - Ditolak 403 bila User-Agent tidak memuat penanda `SIMS-*-Exam/<n>` (sejak 2026-12-13): Exam Key hanya diterbitkan ke browser ujian, bukan ke WebView portal (`SimsApp/<n>`).
   - Berhasil: `{ok, exam_key}` + cookie HttpOnly `sims_ek`.
5. **Exam Key** (`App\Support\ExamKey`): token bertanda tangan server, terikat attempt + perangkat + versi + flavor + kedaluwarsa (durasi attempt + `toleransi_detik`).
   - Dikirim lewat header `X-Sims-Exam-Key` atau cookie `sims_ek`.
   - **Lewat cookie, key hanya sah bila request juga membawa penanda klien yang sesuai flavor-nya** (sejak 2026-12-13): `play`/`kiosk` = UA `SIMS-*-Exam/<n>`, `seb` = UA `SEB/x` atau header hash SEB. Alasannya, semua WebView di aplikasi berbagi satu cookie jar, sehingga `sims_ek` ikut terkirim dari WebView portal yang tidak terkunci. Dari portal, cookie itu kini diperlakukan seperti tidak ada key (gerbang tanpa soal, jawaban → `bukti_shell_hilang` + kunci; ujian `bebas` tetap wajib layar penuh).
   - Lewat header tidak ada syarat UA, karena halaman di portal tidak bisa membaca cookie HttpOnly untuk menyalinnya ke header.
   - Endpoint isi ujian tanpa key sah (pada ujian wajib shell) mencatat `bukti_shell_hilang` dan mengunci attempt.
   - Alamat berawalan `/index.php/` (mis. `/index.php/ujian/...`) tidak lagi dilayani apa adanya (sejak 2026-12-13): GET/HEAD → 301 ke alamat yang sama tanpa awalan, metode lain → 404 (`TolakAwalanIndexPhp`). Dengan begitu pengenalan alamat `/ujian/...` di aplikasi tidak bisa dilewati.
6. Sebelum soal tampil, aplikasi mewajibkan **Jangan Ganggu** dan **pin layar** (lock task).
   - **Persiapan sejak awal:** setelah login, siswa yang belum memberi akses Jangan Ganggu ditawari sekali ("Siapkan HP untuk ujian", bisa *Nanti*, diulang maks 1×/24 jam). Peran dibaca dari `<body data-sims-peran>` (hanya di aplikasi Android); guru/wali/admin tak pernah ditanya. Hasilnya saat admin menyalakan Mode Ujian, HP siswa langsung senyap total + terkunci tanpa sentuhan.
   - **Mode Ujian menjemput siswa:** siswa yang diam di halaman mana pun dibawa ke `/ujian/saya` ≤60 dtk (ticker menangani 403 `{redirect}` dari `EnforceModeUjian`; bila ticker mati, `GET /mode-ujian/cek` tanpa query statistik).
   - **HP tanpa akses Jangan Ganggu** (Android Go, Family Link, ROM vendor): Jangan Ganggu yang dinyalakan siswa sendiri dari panel atas diterima, ujian lanjut otomatis. Setelah ujian aplikasi mengingatkan untuk mematikannya (aplikasi tak berhak mematikan DND milik siswa).
   - Aplikasi tidak pernah menyalakan Jangan Ganggu di luar layar ujian (kebijakan Play).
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
11. **Token FCM hanya saat login.** APK baru mengirim `fcm_token` hanya di body `POST /api/mobile/auth/login` (dan login biometrik); `MobileAuthController::daftarkanFcm` menyimpannya (dilewati diam-diam saat Mode Ujian / toggle `fcm_token` OFF, login tetap sukses). APK baru **tidak** menyediakan bridge `AndroidFcm`, jadi `syncAndroidFcmToken` di layout tidak jalan dan tak ada `POST /notifications/fcm-token` per halaman.
    - Teruji (log server, emulator): login + 8 halaman = 0 POST fcm-token, 0 × 403, 1 baris `user_fcm_tokens`; login saat Mode Ujian = 0 × 403, token dilewati.
    - 403 fcm-token di log produksi berasal dari **APK lama** (POST di setiap halaman, ditolak dini `TolakFcmTokenDini`). Hilang sendiri setelah siswa pindah ke APK baru; jangan hapus `TolakFcmTokenDini` & alias `/fcm/token` selama masa peralihan.
    - Token yang berganti (`onNewToken`) dikirim pada login berikutnya.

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
- Jalankan dengan env netral `UJIAN_SHELL_TOLAK_INTEGRITAS=root,emulator,adb` bila `.env` lokal mengubah nilai itu; kalau tidak, `UjianHardeningTest::test_handshake_menolak_root_emulator_adb` gagal karena env, bukan kode.

## 6. Deploy produksi: cache, session, dan indeks

Heartbeat ujian (tiap 8–11 dtk per siswa), status perangkat, versi jawaban, dan throttle disimpan di **cache**. Jika cache atau session memakai **database**, setiap heartbeat menjadi query MySQL. Hosting saat ini adalah Hostinger shared (non-VPS; batas 20 koneksi MySQL baru per detik, lihat `app/Support/KoneksiPersisten.php`), jadi itu yang paling cepat memicu "server sibuk".

Default di kode bila env kosong: `CACHE_STORE=database`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database` (`config/cache.php`, `config/session.php`, `config/queue.php`). `.env.example` sudah memakai `file`/`file`.

| Kondisi server | Setelan | Catatan |
|---|---|---|
| Redis tersedia (VPS/cloud, ekstensi `redis` aktif) | `CACHE_STORE=redis`, `SESSION_DRIVER=redis` | Paling ringan; `Cache::many` heartbeat = 1 MGET. |
| Shared hosting tanpa Redis (Hostinger shared) | `CACHE_STORE=file`, `SESSION_DRIVER=file` | Tanpa query DB per heartbeat; cocok untuk satu server. |
| Jangan | `database` untuk cache/session | 300 siswa ≈ 190 query/dtk hanya untuk heartbeat (≈32/dtk dengan file/redis). |

**Cek di produksi (tanpa mencetak rahasia)**, dijalankan oleh FL atau tim server dari folder aplikasi:

```bash
php artisan about --only=drivers                  # baris Cache, Session, Queue
php artisan config:show cache.default
php artisan config:show session.driver
grep -E '^(CACHE_STORE|SESSION_DRIVER|QUEUE_CONNECTION)=' .env   # hanya 3 kunci ini, bukan isi .env lain
php -m | grep -i redis                            # ada = ekstensi phpredis tersedia
```

Jangan menempelkan isi `.env` lengkap ke chat atau tiket.

**Mengganti setelan** (di luar jam ujian; device token dan status heartbeat ada di cache, sesi siswa ikut terhapus saat driver session diganti):

1. Ubah `CACHE_STORE`/`SESSION_DRIVER` di `.env` produksi.
2. `php artisan config:cache` (atau `config:clear` bila config tidak di-cache).
3. `php artisan cache:clear`, lalu cek ulang dengan perintah di atas.
4. Pastikan folder `storage/framework/cache` dan `storage/framework/sessions` bisa ditulis web server.

**Indeks** (`2026_12_05_090000_tambah_index_id_siswa_ujian_attempts_dan_id_kelas_siswa`): menambah `siswa(id_kelas)` dan, hanya bila belum ada indeks berawalan `id_siswa`, `ujian_attempts(id_siswa, status)`. Di MySQL, foreign key `ujian_attempts.id_siswa` sudah otomatis punya indeks, jadi bagian itu biasanya dilewati. Migration produksi tetap menunggu persetujuan FL.
