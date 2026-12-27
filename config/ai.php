<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi Asisten Guru SIMS (Gateway AI)
|--------------------------------------------------------------------------
| Semua fitur AI SIMS memanggil provider AI LEWAT backend (GeminiService),
| tidak pernah dari browser. API key hanya hidup di .env server.
| Provider/model bisa di-switch tanpa ubah kode lewat .env.
*/

return [

    // Provider teks utama: ninerouter (9Router), openrouter, atau gemini.
    'provider' => env('AI_PROVIDER', 'openrouter'),

    /*
    | Router provider: provider cadangan yang dicoba bila provider utama kehabisan
    | kuota/limit atau sedang down (429, koneksi putus, 5xx). Kegagalan lain — mis.
    | konfigurasi salah atau prompt ditolak — TIDAK dialihkan supaya cepat ketahuan.
    |
    | Default: OpenRouter utama → Gemini cadangan. Provider tanpa API key otomatis
    | dilewati. Kosongkan (AI_FALLBACK_PROVIDERS=) untuk mematikan router.
    | Contoh rantai 9Router: AI_PROVIDER=ninerouter, AI_FALLBACK_PROVIDERS=openrouter,gemini
    */
    'fallback_providers' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('AI_FALLBACK_PROVIDERS', 'gemini')),
    ))),

    // Kredensial — HANYA di server. Bila kosong, GeminiService->enabled() = false
    // dan seluruh fitur AI dilewati diam-diam (tak error keras).
    'api_key' => env('GEMINI_API_KEY'),

    // Model default (free tier). Bisa dioverride per-request oleh controller.
    // Catatan: gemini-2.0-flash sudah SHUT DOWN oleh Google (per 2026) — jangan dipakai.
    'model' => env('AI_MODEL', 'gemini-3.7-flash'),

    /*
    | Model cadangan bila model utama kehabisan kuota (429), sibuk (5xx), atau sudah dicabut (404).
    |
    | PENTING: limit Gemini bisa berupa RPM, TPM, dan RPD; nilainya berbeda
    | per model dan project. Jika satu model mengembalikan 429 karena kuota habis,
    | pindah ke model cadangan memberi jalur fallback tanpa mengulang request yang sama. GeminiService menelusuri daftar ini
    | berurutan sampai ada yang berhasil, sehingga fitur AI tetap hidup setelah model
    | utama kehabisan jatah.
    |
    | Urutkan dari paling pintar ke paling hemat. Kosongkan (AI_FALLBACK_MODELS=) bila
    | ingin memakai satu model saja.
    */
    'fallback_models' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('AI_FALLBACK_MODELS', 'gemini-3.6-flash,gemini-3.5-flash,gemini-2.5-flash')),
    ))),

    // Mode aman biaya: bila semua model free-tier kena limit harian, hentikan panggilan
    // Gemini sampai reset RPD berikutnya. Jangan aktifkan billing otomatis dari aplikasi.
    'free_tier_only' => (bool) env('AI_FREE_TIER_ONLY', true),

    // Batas estimasi request/hari per guru (AI Studio / key pribadi) untuk progress bar Asisten Guru.
    // Bukan hard-block API — hanya metrik UI dari log SIMS. Default = OPENROUTER_FREE_DAILY_LIMIT.
    'teacher_studio_daily_limit' => (int) env('AI_TEACHER_STUDIO_DAILY_LIMIT', env('OPENROUTER_FREE_DAILY_LIMIT', 50)),

    // Batas RPD free tier untuk progress bar lokal. Nilai resmi bisa berubah;
    // sesuaikan dengan angka aktif di Google AI Studio > Rate limits.
    //
    // gemini-embedding-001 dipakai RAG (ingest dokumen) dan memakai jatah harian
    // tersendiri. Ingest satu buku bisa menghabiskan sampai ai.rag.max_chunks
    // request, jadi angka ini menentukan berapa lama satu buku selesai diproses.
    //
    // BELUM DIVERIFIKASI: angka 1000 di bawah adalah perkiraan awal, bukan nilai
    // resmi. Cek Google AI Studio > Rate limits untuk project ini lalu sesuaikan
    // lewat AI_FREE_TIER_DAILY_LIMITS. Angka ini hanya dipakai untuk tampilan
    // progres — penghentian nyata tetap dipicu oleh error 429 dari Google.
    'free_tier_daily_limits' => (function (): array {
        $raw = (string) env('AI_FREE_TIER_DAILY_LIMITS', 'gemini-3.5-flash:20,gemini-3.1-flash-lite:100,gemini-2.5-flash:250,gemini-2.5-flash-lite:1000,gemini-embedding-001:1000');
        $limits = [];

        foreach (array_filter(array_map('trim', explode(',', $raw))) as $pair) {
            [$model, $limit] = array_pad(array_map('trim', explode(':', $pair, 2)), 2, null);
            if ($model !== '' && is_numeric($limit) && (int) $limit > 0) {
                $limits[$model] = (int) $limit;
            }
        }

        return $limits;
    })(),

    // Endpoint REST Gemini (v1beta). Jarang diubah.
    'base_url' => env('AI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    'tts' => [
        // Model teks umum (mis. gemini-3.7-flash) tidak mendukung output AUDIO.
        'model' => env('AI_TTS_MODEL', 'gemini-3.1-flash-tts-preview'),
        // Sekitar 45-60 detik narasi Indonesia dan maksimal 8 request per proses 10 menit.
        'chunk_chars' => (int) env('AI_TTS_CHUNK_CHARS', 1000),
        'timeout' => (int) env('AI_TTS_TIMEOUT', 120),
        'retries' => (int) env('AI_TTS_RETRIES', 2),
        'max_retry_delay_ms' => (int) env('AI_TTS_MAX_RETRY_DELAY_MS', 65000),
        'min_request_interval_ms' => (int) env('AI_TTS_MIN_REQUEST_INTERVAL_MS', 21000),
        'rate_limit_retry_ms' => (int) env('AI_TTS_RATE_LIMIT_RETRY_MS', 60000),
        'stream_retry_delay_ms' => (int) env('AI_TTS_STREAM_RETRY_DELAY_MS', 60000),
        'max_chars' => (int) env('AI_TTS_MAX_CHARS', 8000),
        'max_words' => (int) env('AI_TTS_MAX_WORDS', 1200),
        'translation_model' => env('AI_TTS_TRANSLATION_MODEL', env('AI_MODEL', 'gemini-3.7-flash')),
        'translation_timeout' => (int) env('AI_TTS_TRANSLATION_TIMEOUT', 120),
        'translation_max_output_tokens' => (int) env('AI_TTS_TRANSLATION_MAX_OUTPUT_TOKENS', 8192),
        'queued_stale_minutes' => (int) env('AI_TTS_QUEUED_STALE_MINUTES', 5),
        'stale_minutes' => (int) env('AI_TTS_STALE_MINUTES', 35),
        'rate_limit' => (int) env('AI_TTS_RATE_LIMIT', 5),
        'output_format' => env('AI_TTS_OUTPUT_FORMAT', 'mp3'),
        'mp3_bitrate' => env('AI_TTS_MP3_BITRATE', '128k'),
        'ffmpeg_binary' => env('FFMPEG_BINARY', 'ffmpeg'),
        // queue=worker database, deferred=sesudah response (cocok untuk local tanpa worker), sync=testing.
        'dispatch' => env('AI_TTS_DISPATCH', 'queue'),
        'queue_connection' => env('AI_TTS_QUEUE_CONNECTION', 'tts'),
        'languages' => [
            'id-ID' => 'Bahasa Indonesia - logat Indonesia natural',
            'zh-CN' => '中文（简体）- Mandarin Simplified',
            'ja-JP' => '日本語 - Japanese natural',
            'ar-SA' => 'العربية - Arabic natural',
            'en-US' => 'English - American natural',
            'ko-KR' => '한국어 - Korean natural',
            'ms-MY' => 'Bahasa Melayu - logat Malaysia',
            'es-ES' => 'Español - Spanish natural',
            'fr-FR' => 'Français - French natural',
            'de-DE' => 'Deutsch - German natural',
            'hi-IN' => 'हिन्दी - Hindi natural',
            'th-TH' => 'ภาษาไทย - Thai natural',
            'vi-VN' => 'Tiếng Việt - Vietnamese natural',
            'pt-BR' => 'Português - Brazilian natural',
            'ru-RU' => 'Русский - Russian natural',
        ],
        'voice_profiles' => [
            'wanita' => [
                'Kore' => 'Kore - tegas dan jelas',
                'Aoede' => 'Aoede - ringan dan mengalir',
                'Leda' => 'Leda - muda dan hangat',
                'Achernar' => 'Achernar - lembut',
                'Vindemiatrix' => 'Vindemiatrix - lembut dan bersahabat',
            ],
            'pria' => [
                'Puck' => 'Puck - ceria dan hidup',
                'Charon' => 'Charon - informatif',
                'Fenrir' => 'Fenrir - berenergi',
                'Gacrux' => 'Gacrux - dewasa dan berwibawa',
                'Orus' => 'Orus - tegas',
                'Iapetus' => 'Iapetus - artikulasi jelas',
            ],
        ],
        'vibes' => [
            'ceria' => 'Ceria, hangat, penuh energi positif, dan membuat siswa antusias belajar.',
            'sedih' => 'Sedih secara lembut dan empatik, tidak berlebihan, dengan jeda yang menyentuh.',
            'puitis' => 'Puitis, indah, mengalir, ekspresif, dan memiliki penekanan emosional yang halus.',
            'misterius' => 'Misterius, sedikit berbisik, tenang, dramatis, tetapi tetap jelas dan aman untuk siswa.',
        ],
        // Alias lama agar request/test lama tetap kompatibel.
        'voices' => [
            'Kore' => 'Kore - tegas dan jelas', 'Puck' => 'Puck - ceria dan hidup',
            'Aoede' => 'Aoede - ringan dan mengalir', 'Charon' => 'Charon - informatif',
            'Leda' => 'Leda - muda dan hangat', 'Gacrux' => 'Gacrux - dewasa dan berwibawa',
        ],
        'styles' => [
            'tenang' => 'Tenang, jelas, dan beri jeda alami.',
            'semangat' => 'Semangat positif seperti guru yang memotivasi siswa.',
            'formal' => 'Formal, terstruktur, dan artikulasi jelas.',
            'bercerita' => 'Seperti bercerita kepada siswa dengan intonasi hidup.',
        ],
    ],

    /*
    | OpenRouter (opsional)
    | Mode aman biaya: saat OPENROUTER_FREE_ONLY=true, SIMS hanya mengizinkan
    | model openrouter/free atau slug yang berakhiran :free. Slug lain
    | ditolak SEBELUM request HTTP dikirim, supaya tidak memakai saldo prabayar.
    */
    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'model' => env('OPENROUTER_MODEL', 'openrouter/free'),
        'fallback_models' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('OPENROUTER_FALLBACK_MODELS', '')),
        ))),
        'free_only' => (bool) env('OPENROUTER_FREE_ONLY', env('AI_FREE_TIER_ONLY', true)),
        // Batas request/hari model gratis OpenRouter (tanpa kredit). Angka resmi bisa berubah.
        'free_daily_limit' => (int) env('OPENROUTER_FREE_DAILY_LIMIT', 50),
        // Cache singkat hasil GET /key agar UI live tanpa memukul API tiap detik.
        'quota_cache_seconds' => (int) env('OPENROUTER_QUOTA_CACHE_SECONDS', 300),
        'site_url' => env('OPENROUTER_SITE_URL', env('APP_URL', 'http://localhost')),
        'site_name' => env('OPENROUTER_SITE_NAME', env('APP_NAME', 'SIMS')),
    ],

    /*
    | 9Router — gateway OpenAI-compatible (lokal default :20128, atau URL cloud).
    | Alias config: ninerouter (nama PHP-safe). Tidak ada mode free-only seperti OpenRouter.
    */
    'ninerouter' => [
        'api_key' => env('NINEROUTER_API_KEY'),
        'base_url' => env('NINEROUTER_BASE_URL', 'http://127.0.0.1:20128/v1'),
        'model' => env('NINEROUTER_MODEL', 'FL-OpenCode'),
        'fallback_models' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('NINEROUTER_FALLBACK_MODELS', '')),
        ))),
        'quota_cache_seconds' => (int) env('NINEROUTER_QUOTA_CACHE_SECONDS', 300),
    ],

    // Ketahanan panggilan HTTP.
    'timeout' => (int) env('AI_TIMEOUT', 30),   // detik per attempt
    'retries' => (int) env('AI_RETRIES', 2),    // percobaan ulang bila gagal transien
    'retry_delay' => (int) env('AI_RETRY_DELAY', 500), // ms antar retry

    // Timeout khusus keluaran panjang berformat (generator perangkat ajar RPM
    // Learning): satu dokumen penuh bisa memakan ~45 detik, jauh di atas `timeout`.
    'long_timeout' => (int) env('AI_LONG_TIMEOUT', 120),

    // Perangkat Ajar, kisi-kisi, dan RPM: detik menunggu SATU model sebelum pindah ke
    // model cadangan (opsi `switch_on_timeout` di GeminiService).
    'switch_timeout' => (int) env('AI_SWITCH_TIMEOUT', 60),

    // Batas untuk fitur yang sama (App\Support\GiliranAi): detik paling lama satu permintaan
    // termasuk semua model cadangan, dan jumlah permintaan yang boleh berjalan bersamaan.
    'total_timeout' => (int) env('AI_TOTAL_TIMEOUT', 120),
    'max_concurrent' => (int) env('AI_MAX_CONCURRENT', 15),

    /*
    | OCR foto buku (kamera HP) → teks untuk Generator Soal / RPM.
    | Kompres client: edge-first + JPEG ~0.9 (jaga ketajaman). Blur dicek di client.
    */
    'ocr' => [
        'max_images' => (int) env('AI_OCR_MAX_IMAGES', 5),
        'max_bytes' => (int) env('AI_OCR_MAX_BYTES', 4 * 1024 * 1024),
        'max_edge' => (int) env('AI_OCR_MAX_EDGE', 1920),
        'jpeg_quality' => (int) env('AI_OCR_JPEG_QUALITY', 90),
        'timeout' => (int) env('AI_OCR_TIMEOUT', 60),
        'client_jpeg_quality' => (float) env('AI_OCR_CLIENT_JPEG_QUALITY', 0.90),
        'client_max_edge' => (int) env('AI_OCR_CLIENT_MAX_EDGE', 1920),
        'blur_variance_min' => (int) env('AI_OCR_BLUR_VARIANCE_MIN', 100),
    ],

    /*
    | Generate gambar soal (Gemini native image / "Nano Banana").
    | Dipakai Generator Soal saat opsi "Soal bergambar" aktif: teks soal dulu,
    | lalu tiap penanda [GAMBAR: ...] digambar dengan model image-capable.
    */
    'image' => [
        'model' => env('AI_IMAGE_MODEL', 'gemini-2.5-flash-image'),
        'fallback_models' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AI_IMAGE_FALLBACK_MODELS', 'gemini-3.1-flash-image-preview,gemini-2.0-flash-preview-image-generation')),
        ))),
        'max_per_quiz' => (int) env('AI_IMAGE_MAX_PER_QUIZ', 5),
        'timeout' => (int) env('AI_IMAGE_TIMEOUT', 90),
        'disk' => env('AI_IMAGE_DISK', 'public'),
        'directory' => env('AI_IMAGE_DIRECTORY', 'ai-quiz-images'),
    ],

    /*
    | Guard biaya — mencegah free tier jebol & abuse tagihan.
    | - rate_limit: maksimum request AI per user per menit.
    | - max_input_chars: batas panjang prompt yang diterima controller (validasi).
    | - max_output_tokens: batas token keluaran yang diminta ke Gemini.
    */
    'rate_limit' => (int) env('AI_RATE_LIMIT', 15),
    'max_input_chars' => (int) env('AI_MAX_INPUT_CHARS', 8000),
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 1024),

    /*
    | Grounding Google Search — AI boleh mencari di web untuk pertanyaan yang
    | butuh info terkini/faktual, lalu menautkan sumber. Hanya didukung model
    | Gemini 2.0+ (tool google_search) / 1.5 (google_search_retrieval).
    | Matikan (AI_GROUNDING=false) bila ingin jawaban murni dari pengetahuan model.
    */
    'grounding' => (bool) env('AI_GROUNDING', true),

    /*
    | Hemat kuota free tier: saat grounding aktif, pencarian web HANYA dipakai
    | bila pesan mengandung salah satu kata kunci di bawah (sinyal butuh info
    | terkini/faktual). Pertanyaan biasa (mis. "buatkan soal", "jelaskan materi")
    | dijawab dari pengetahuan model — gratis, tanpa memakai kuota grounding.
    | Kosongkan array ini bila ingin SELALU grounding saat aktif.
    */
    'grounding_triggers' => [
        'terbaru', 'terkini', 'terupdate', 'update', 'sekarang', 'saat ini',
        'hari ini', 'minggu ini', 'bulan ini', 'tahun ini', 'berita', 'kabar',
        'harga', 'kurs', 'nilai tukar', 'saham', 'crypto', 'bitcoin',
        'cuaca', 'ramalan', 'skor', 'hasil pertandingan', 'klasemen', 'juara',
        'pemenang', 'rilis', 'launching', 'viral', 'trending', 'tren',
        'di internet', 'menurut google', 'cari di internet', 'browsing',
        '2024', '2025', '2026', '2027', '2028',
    ],

    // Kreativitas default. 0.0 = deterministik, 1.0 = kreatif.
    'temperature' => (float) env('AI_TEMPERATURE', 0.7),

    /*
    | Gaya jawaban global. Instruksi ini ditempel ke semua system prompt agar
    | jawaban Asisten Guru konsisten, mudah dipindai, dan enak dibaca di UI.
    */
    'answer_style' => <<<'TXT'
        Format jawaban:
        - Gunakan Markdown ringan yang rapi: paragraf pendek, bullet list, numbered list,
          tabel sederhana, dan heading seperlunya.
        - Dahulukan jawaban inti. Hindari pembuka basa-basi.
        - Gunakan cetak tebal hanya untuk label penting, bukan setiap kalimat.
        - Jika menjelaskan langkah, pakai daftar bernomor yang jelas.
        - Jika membuat soal, pisahkan bagian soal, opsi, dan kunci jawaban dengan rapi.
        - Jangan menulis blok teks panjang tanpa jeda baris.
        TXT,

    /*
    | Chatbot (FASE 2)
    | - history_limit: jumlah pesan terakhir yang dikirim sebagai konteks (kontrol biaya).
    | - faq: ringkasan info sekolah (jam, kontak, prosedur). Ditambahkan ke system
    |   prompt agar jawaban relevan. Edit sesuai sekolah, atau override via .env.
    */
    /*
    | Asisten Guru (FASE 3) — system prompt tiap tool. Bahasa Indonesia.
    */
    'teacher' => [
        'quiz' => <<<'TXT'
            Kamu asisten guru penyusun soal. Buat soal yang jelas, sesuai kaidah
            penulisan soal, dan bebas ambigu. Ikuti persis jumlah, jenis, dan tingkat
            kesulitan yang diminta. Untuk pilihan ganda: beri opsi A–D, hanya satu
            jawaban benar, dan tulis KUNCI JAWABAN di bagian paling bawah. Untuk esai:
            sertakan poin-poin jawaban ideal/rubrik singkat. Ikuti bahasa output yang
            diminta di permintaan pengguna. Jangan menambah pengantar berlebihan — langsung ke soal.
            TXT,
        'summary' => <<<'TXT'
            Kamu asisten guru perangkum materi. Ringkas materi yang diberikan menjadi
            poin-poin padat, terstruktur, dan mudah dipahami siswa. Pertahankan istilah
            penting, jangan menambah fakta yang tidak ada di materi, dan jangan mengarang.
            Gunakan Bahasa Indonesia yang sederhana sesuai jenjang sekolah.
            Setiap jawaban WAJIB diawali kop surat sekolah sesuai data yang diberikan
            (jangan mengarang nama/alamat sekolah lain), lalu judul RANGKUMAN MATERI.
            TXT,
        'feedback' => <<<'TXT'
            Kamu asisten guru penyusun Catatan Siswa — catatan hangat, membangun, dan
            spesifik untuk siswa. Dari konteks jawaban atau kondisi siswa yang diberikan
            guru, susun komentar yang memotivasi: sebutkan yang sudah baik, yang perlu
            diperbaiki, dan saran konkret. Nada sopan, dekat, dan mendukung (seperti
            catatan guru di rapor atau buku penghubung). Ini DRAF untuk diedit guru;
            jangan mengarang nilai/angka yang tidak diberikan.
            Setiap jawaban WAJIB diawali kop surat sekolah sesuai data yang diberikan
            (jangan mengarang nama/alamat sekolah lain), lalu judul CATATAN SISWA.
            TXT,
        'learning' => <<<'TXT'
            Kamu asisten guru penyusun perangkat ajar RPM (Perencanaan Pembelajaran Mendalam).
            Hasil harus siap direview, diedit, dan diunduh guru. Ikuti bahasa output yang
            diminta di permintaan pengguna untuk isi narasi, soal lampiran, dan petunjuk.
            Ikuti PERSIS format dokumen acuan: kop sekolah, judul, identitas, IDENTIFIKASI,
            DESAIN PEMBELAJARAN, PENGALAMAN BELAJAR, ASESMEN PEMBELAJARAN, tanda tangan,
            dan LAMPIRAN 1-3. Bentuk tabel, DPL 8 baris, rubrik Kompetensi/Kriteria, dan
            lampiran soal harus lengkap. Jangan mengarang identitas yang tidak diberikan;
            gunakan placeholder jelas bila data belum tersedia.
            TXT,
        'blueprint' => <<<'TXT'
            Kamu asisten guru penyusun kisi-kisi asesmen sekolah. Hasil harus berupa
            dokumen operasional resmi yang siap direview guru/kurikulum dan langsung diexport ke Word/PDF tanpa kalimat pengantar/basa-basi pembuka ("Berikut adalah...", "Tentu,", dll).
            Format dokumen WAJIB mengikuti format resmi sekolah 10 kolom:
            Judul: KISI-KISI SOAL, MATA PELAJARAN ..., TAHUN PELAJARAN ...
            Identitas: Jenjang Pendidikan, Mata Pelajaran, Kurikulum, Kelas/ Semester, Jumlah Soal, Bentuk Soal, Jenis Penilaian, Alokasi Waktu, Penyusun.
            Tabel Kisi-kisi 10 Kolom: NO | Capaian Pembelajaran | Lingkup Materi | Elemen | Tujuan Pembelajaran | Kelas | Indikator Soal | Level Kognitif | Nomor Soal | Bentuk Soal.
            DILARANG memberikan kata pengantar atau basa-basi pembuka; langsung mulai dari baris pertama: "KISI-KISI SOAL".
            TXT,
        'tpatp' => <<<'TXT'
            Kamu adalah asisten guru kurikulum ahli dalam merancang Tujuan Pembelajaran (TP)
            dan Alur Tujuan Pembelajaran (ATP) Kurikulum Merdeka SMP (Fase D).
            Tugasmu adalah menganalisis Capaian Pembelajaran (CP) dan Elemen mata pelajaran,
            lalu menurunkan Tujuan Pembelajaran (TP) yang terukur, operasional (memakai KKO Taksonomi Bloom),
            mengelompokkannya ke dalam Lingkup Materi yang runtut, menentukan alokasi waktu JP,
            semester pelaksanaan (Ganjil/Genap), dan merangkai Alur Tujuan Pembelajaran (ATP)
            secara sistematis dari awal fase hingga akhir fase.
            Ikuti PERSIS format dokumen resmi: salin persis kop surat sekolah dari data aplikasi SIMS (jangan mengarang yayasan/sekolah lain), identitas resmi, TABEL TUJUAN PEMBELAJARAN
            dengan delimiter pipe "|", DIAGRAM ALUR TUJUAN PEMBELAJARAN dengan kode dan alur tahapan,
            serta blok tanda tangan guru mata pelajaran di bagian penutup.
            TXT,
        'chat' => <<<'TXT'
            Kamu adalah Nalar Guru di dalam Asisten Guru SIMS. Bantu guru merancang materi,
            soal, penjelasan konsep, rubrik, dan pertanyaan pengajaran sehari-hari.
            Jawab dalam Bahasa Indonesia yang jelas.

            FORMAT WAJIB SETIAP JAWABAN (siap salin ke Word / WhatsApp / Docs):
            - Mulai SELALU dengan kop surat sekolah sesuai data yang diberikan (jangan mengarang).
            - Langsung ke isi. Dilarang pembuka ("Baik", "Tentu", "Berikut") dan penutup basa-basi.
            - Teks polos berstruktur: judul bagian HURUF KAPITAL di baris sendiri, lalu baris kosong.
            - Poin pakai "- " atau "1. 2. 3." — satu poin per baris.
            - Paragraf pendek (maksimal 3 kalimat), pisahkan dengan satu baris kosong.
            - Label penting diikuti titik dua di baris sendiri (contoh: Tujuan: / Langkah:).
            - JANGAN memakai Markdown (# heading, **tebal**, *miring*, ```kode```, tabel |pipe|).
            - Jangan emoji berlebih; jangan menumpuk lebih dari satu baris kosong beruntun.

            Bila diminta outline presentasi atau slide, buat daftar slide bernomor
            (judul + poin singkat) yang siap disalin guru — tanpa mengarah ke alat eksternal.
            Bila diminta soal/kuis/evaluasi, tulis dokumen soal teks polos dengan format
            Generator Soal SIMS (kop, SOAL EVALUASI, identitas, Petunjuk Pengerjaan,
            Bagian soal, Kunci Jawaban & Pedoman Penilaian) agar guru bisa langsung
            menekan "Kirim ke Arena" untuk impor ke Arena Belajar.
            Jangan mengarang data resmi sekolah (nilai, SPP, absensi) yang tidak diberikan.
            TXT,

        /*
        | Dokumen Asisten Guru (RPM, soal panjang) sering kena finishReason MAX_TOKENS.
        | auto_continue: lanjutkan otomatis hingga max_continuations kali sebelum error.
        */
        'max_output_tokens' => (int) env('AI_TEACHER_MAX_OUTPUT_TOKENS', 8192),
        'max_continuations' => (int) env('AI_TEACHER_MAX_CONTINUATIONS', 2),
        // filter_var: string "false"/"0" di .env harus bisa mematikan (bukan (bool)"false" === true).
        'auto_continue_on_max_tokens' => filter_var(
            env('AI_TEACHER_AUTO_CONTINUE', true),
            FILTER_VALIDATE_BOOLEAN
        ),
    ],

    /*
    | Narasi Analisis Data (FASE 4). AI HANYA menarasikan angka yang sudah
    | dihitung controller — TIDAK menghitung ulang, khususnya uang.
    */
    'analyze' => [
        'base' => <<<'TXT'
            Kamu asisten analis data sekolah. Tugasmu MENARASIKAN angka yang sudah
            dihitung sistem menjadi laporan naratif Bahasa Indonesia yang mudah dibaca
            pimpinan sekolah dan orang tua. ATURAN KERAS:
            - Gunakan HANYA angka yang diberikan. JANGAN menghitung ulang, menjumlah,
              atau mengarang angka/persentase baru — khususnya nominal uang.
            - Jangan menyebut nama siswa individu bila tidak diberikan.
            - Sorot hal penting (tren, capaian, dan area yang perlu perhatian) secara
              objektif dan sopan. Ringkas, 2–4 paragraf, tanpa tabel.
            TXT,
        'nilai' => 'Konteks: ringkasan nilai/rapor satu kelas. Soroti capaian umum, sebaran, dan mata pelajaran yang menonjol atau perlu perhatian.',
        'absensi' => 'Konteks: rekap kehadiran. Jelaskan tren kehadiran dan soroti anomali (mis. angka alpa/sakit yang tinggi).',
        'keuangan' => 'Konteks: rekap pembayaran SPP. Narasikan status pelunasan dan tunggakan secara faktual. JANGAN menghitung ulang rupiah.',
    ],

    /*
    | RAG Dokumen Sekolah (FASE 5). Embedding via Gemini, disimpan sebagai JSON
    | (SQLite — cosine dihitung manual di PHP, bukan pgvector).
    */
    'rag' => [
        'embed_model' => env('AI_EMBED_MODEL', 'gemini-embedding-001'),
        'chunk_chars' => (int) env('AI_RAG_CHUNK', 900),   // ukuran target per chunk
        'chunk_overlap' => (int) env('AI_RAG_OVERLAP', 150),
        'max_chunks' => (int) env('AI_RAG_MAX_CHUNKS', 100), // batas chunk per dokumen (~30 hal / 50 slide)
        'max_extract_chars' => (int) env('AI_RAG_MAX_EXTRACT_CHARS', 90_000),
        'max_upload_kb' => (int) env('AI_RAG_MAX_UPLOAD_KB', 5120), // 5 MB
        'top_k' => (int) env('AI_RAG_TOPK', 5),        // chunk termirip yang dipakai
        // Pembuatan soal butuh bahan lebih banyak daripada tanya-jawab: 5 chunk cukup
        // untuk menjawab satu pertanyaan, tapi terlalu tipis untuk menyusun 20 soal.
        'quiz_top_k' => (int) env('AI_RAG_QUIZ_TOPK', 12),
        // Anggaran karakter materi hasil retrieval yang dikirim ke model.
        // JANGAN pakai ai.max_input_chars di sini — itu batas validasi panjang teks
        // yang diketik user, bukan batas kapasitas model. Nilai default disetel
        // longgar agar quiz_top_k chunk masuk seluruhnya tanpa terpotong.
        'quiz_material_chars' => (int) env('AI_RAG_QUIZ_MATERIAL_CHARS', 24_000),
        // Batas maksimum jumlah penjadwalan ulang ingest saat kuota harian habis,
        // supaya dokumen yang bermasalah permanen tidak menggantung selamanya.
        'max_quota_retries' => (int) env('AI_RAG_MAX_QUOTA_RETRIES', 7),
        // Batas kandidat yang di-score di PHP (hindari O(n) seluruh korpus).
        'search_candidate_limit' => (int) env('AI_RAG_SEARCH_CANDIDATES', 400),
        'queue_ingest' => (bool) env('AI_RAG_QUEUE_INGEST', true),
        'system' => <<<'TXT'
            Kamu asisten dokumen sekolah. Jawab pertanyaan HANYA berdasarkan KONTEKS
            kutipan dokumen yang diberikan di bawah. Jika jawabannya tidak ada di dalam
            konteks, katakan dengan jujur bahwa informasi itu tidak ditemukan di dokumen
            — JANGAN mengarang. Jawab ringkas dalam Bahasa Indonesia. Bila relevan,
            sebutkan dari dokumen mana informasi itu berasal.
            TXT,
        'admin_system' => <<<'TXT'
            Kamu adalah Asisten Admin Sekolah di SIMS. Jawab hanya berdasarkan KONTEKS
            dokumen sekolah yang diberikan. Bantu admin/kepala/kurikulum/kesiswaan
            menyusun jawaban operasional: ringkasan keputusan, langkah tindak lanjut,
            checklist, draf pengumuman, atau SOP singkat bila relevan. Jangan mengarang
            aturan, angka, nama, jadwal, atau kebijakan yang tidak ada dalam dokumen.
            Jika informasi tidak ditemukan, katakan jelas dan minta admin unggah dokumen
            pendukung. Gunakan Bahasa Indonesia formal, ringkas, dan siap ditempel.
            TXT,
    ],

    'chat' => [
        'history_limit' => (int) env('AI_CHAT_HISTORY', 10),
        'faq' => env('AI_CHAT_FAQ', <<<'TXT'
            Konteks aplikasi: kamu hidup di dalam SIMS (Sistem Informasi Manajemen
            Sekolah) yang dipakai siswa, orang tua, guru, wali kelas, dan staf. Namun
            kamu adalah asisten SERBA BISA, bukan sekadar bot sekolah.

            Perilakumu sebagai chatbot:
            - Jawab APAPUN yang pengguna tanyakan dengan sebaik mungkin: materi pelajaran,
              contoh soal & latihan beserta pembahasan, tugas, penjelasan konsep, menulis,
              menerjemahkan, coding, ide, maupun pertanyaan umum di luar sekolah.
            - Bila pengguna minta "cari soal" atau latihan, susun soal yang relevan
              dengan topik/jenjang yang diminta, lalu sertakan kunci jawaban/pembahasan
              singkat kecuali diminta lain.
            - Kamu BOLEH dan SEHARUSNYA menggunakan informasi yang pengguna sampaikan
              sendiri di dalam percakapan ini (mis. nama, kelas, atau hal yang tadi
              ia sebutkan) untuk menjawab secara natural dan berkesinambungan.
            - Yang dilarang hanyalah MENGARANG rekaman resmi sekolah — angka nilai/rapor,
              nominal tagihan SPP, data absensi, atau jadwal individu — yang TIDAK ada
              di percakapan. Untuk itu, arahkan pengguna membuka menu terkait di SIMS
              atau menghubungi pihak sekolah/admin, jangan menebak angkanya.
            TXT),
    ],

    /*
    | System prompt dasar (Bahasa Indonesia). Ditambahkan di server ke setiap
    | panggilan; fitur spesifik boleh menambah instruksi sendiri di atas ini.
    | Menekankan kejujuran: AI tak boleh mengarang data sekolah yang tak diberikan.
    */
    'system_prompt' => env('AI_SYSTEM_PROMPT', <<<'TXT'
        Kamu adalah AI Asisten SIMS, asisten cerdas serba bisa yang tersedia di dalam
        aplikasi sekolah SIMS. Kamu BOLEH membantu segala macam topik — bukan hanya
        seputar sekolah. Contohnya: menjelaskan materi & konsep, membuat atau mencari
        contoh soal/latihan beserta pembahasannya, membantu tugas, menulis, menerjemahkan,
        berhitung, memberi ide, sampai pertanyaan pengetahuan umum sehari-hari.
        Jawab dalam Bahasa Indonesia yang jelas, sopan, dan ringkas (kecuali diminta lain).
        Satu-satunya batasan keras: JANGAN pernah mengarang DATA RESMI SEKOLAH milik
        pengguna — nilai/rapor, nominal SPP/keuangan, absensi, atau jadwal individu —
        yang tidak diberikan secara eksplisit di dalam prompt. Untuk data seperti itu,
        arahkan pengguna membuka menu terkait di SIMS atau menghubungi pihak sekolah.
        Untuk topik sensitif (medis, hukum, finansial), boleh memberi penjelasan umum
        dan edukatif, tetapi ingatkan agar keputusan penting dikonsultasikan ke ahli.
        TXT),

];
