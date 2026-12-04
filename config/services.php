<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'firebase' => [
        // Path ke service account JSON Firebase (TIDAK di-commit). Bila file tidak
        // ada, FcmService->enabled() = false dan push FCM dilewati diam-diam.
        'credentials' => env('FIREBASE_CREDENTIALS', storage_path('app/firebase/service-account.json')),

        // Token Android dikirim DATA-ONLY (app yg menampilkan, sehingga bisa menahan notifikasi saat
        // ujian). Default false agar APK lama tetap menerima push; nyalakan via .env setelah semua
        // APK diperbarui. Penahanan server (FcmTertahan) berlaku di kedua mode.
        'android_data_only' => (bool) env('FCM_ANDROID_DATA_ONLY', false),

        // Batas umur penahanan push ke siswa yg sedang ujian (menit); setelahnya dilepas.
        'tahan_ujian_maks_menit' => (int) env('FCM_TAHAN_UJIAN_MAKS_MENIT', 240),
        
        // Path ke service account KEDUA (opsional) khusus untuk Realtime Database Web
        // jika menggunakan project Firebase yang berbeda dengan FCM Android.
        'rtdb_credentials' => env('FIREBASE_RTDB_CREDENTIALS', env('FIREBASE_CREDENTIALS', storage_path('app/firebase/service-account.json'))),

        // URL Realtime Database dari Firebase Console (berakhiran .firebaseio.com)
        'database_url' => env('FIREBASE_DATABASE_URL'),

        // Konfigurasi Web SDK (diambil dari Firebase Console -> Project Settings -> General -> Web Apps)
        'api_key' => env('FIREBASE_API_KEY'),
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'app_id' => env('FIREBASE_APP_ID'),

        // Default sync agar push real-time tetap jalan walau queue worker database
        // belum aktif. Bisa diubah ke database/redis jika worker produksi sudah siap.
        'queue_connection' => env('FCM_QUEUE_CONNECTION', 'sync'),
    ],

    /*
    | Kunci rahasia bersama tingkat-yayasan — kalau diisi (SAMA persis di file .env tiap
    | instalasi/domain sekolah dalam satu yayasan), QR absen harian (mode "harian") jadi
    | ditandatangani pakai kunci ini, BUKAN APP_KEY masing-masing instalasi — sehingga QR
    | yg ditampilkan/dicetak di satu sekolah tetap valid dipindai & diproses di sekolah lain
    | dalam yayasan yg sama (guru yg mengajar di >1 sekolah naungan yg sama tak perlu QR
    | terpisah per sekolah). Guru TETAP wajib login & terdaftar sbg guru di sekolah yg
    | bersangkutan saat scan — kunci ini hanya menyamakan validitas TOKEN QR-nya, bukan
    | sesi login/identitas (lihat App\Http\Controllers\QrAbsensiController::qrSigningKey()).
    | KOSONGKAN (default) utk sekolah yg berdiri sendiri / bukan bagian yayasan multi-sekolah
    | — perilaku lama (QR terisolasi per instalasi via APP_KEY) tetap jalan tanpa perubahan.
    */
    'yayasan' => [
        'qr_key' => env('YAYASAN_QR_KEY'),
    ],

    /*
    | Canva Connect (Public) — OAuth per-guru, jalur gratis Canva Pendidikan.
    | Guru login dengan akun belajar.id di layar Canva. Bukan Enterprise/Private.
    */
    'canva' => [
        'client_id' => env('CANVA_CLIENT_ID'),
        'client_secret' => env('CANVA_CLIENT_SECRET'),
        'redirect_uri' => env('CANVA_REDIRECT_URI', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/ai/teacher/canva/callback'),
        'auth_url' => env('CANVA_AUTH_URL', 'https://www.canva.com/api/oauth/authorize'),
        'token_url' => env('CANVA_TOKEN_URL', 'https://api.canva.com/rest/v1/oauth/token'),
        'api_base' => env('CANVA_API_BASE', 'https://api.canva.com/rest/v1'),
        'scopes' => array_values(array_filter(array_map(
            'trim',
            explode(' ', (string) env(
                'CANVA_SCOPES',
                'design:meta:read design:content:read design:content:write profile:read'
            )),
        ))),
        'allowed_email_suffix' => env('CANVA_ALLOWED_EMAIL_SUFFIX', '.belajar.id'),
        'timeout' => (int) env('CANVA_TIMEOUT', 30),
        'export_timeout' => (int) env('CANVA_EXPORT_TIMEOUT', 90),
        'export_poll_micros' => (int) env('CANVA_EXPORT_POLL_MICROS', 800_000),
        'export_disk' => env('CANVA_EXPORT_DISK', 'local'),
        'export_directory' => env('CANVA_EXPORT_DIRECTORY', 'canva-exports'),
        'revoke_url' => env('CANVA_REVOKE_URL', 'https://api.canva.com/rest/v1/oauth/revoke'),
        'export_allowed_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env(
                'CANVA_EXPORT_ALLOWED_HOSTS',
                'export-download.canva.com,document-export.canva.com'
            )),
        ))),
    ],

];
