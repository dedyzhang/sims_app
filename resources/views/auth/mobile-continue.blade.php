<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>Sedang masuk…</title>
    {{-- Halaman jembatan login aplikasi Android (FL 07-12-2026). Sengaja ringan: tanpa font/CSS
         eksternal & tanpa polling — tepat SATU request tukar kode, lalu pindah halaman. --}}
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; }
        .kartu { background: #fff; border-radius: 16px; padding: 28px 24px; max-width: 360px; width: calc(100% - 48px);
                 text-align: center; box-shadow: 0 10px 30px rgba(15, 23, 42, .08); }
        .putar { width: 36px; height: 36px; margin: 0 auto 16px; border-radius: 50%;
                 border: 4px solid #cbd5e1; border-top-color: #2563eb; animation: putar 0.9s linear infinite; }
        @keyframes putar { to { transform: rotate(360deg); } }
        h1 { font-size: 18px; margin: 0 0 8px; }
        p { font-size: 14px; color: #475569; margin: 0; line-height: 1.5; }
        .gagal .putar { display: none; }
        .gagal h1 { color: #b91c1c; }
        a.tombol { display: none; margin-top: 18px; padding: 10px 16px; border-radius: 10px; background: #2563eb;
                   color: #fff; text-decoration: none; font-weight: 600; font-size: 14px; }
        .gagal a.tombol { display: inline-block; }
    </style>
</head>
<body>
    <div class="kartu" id="kartu" role="status" aria-live="polite">
        <div class="putar" aria-hidden="true"></div>
        <h1 id="judul">Sedang masuk…</h1>
        <p id="pesan">Mohon tunggu sebentar.</p>
        <a class="tombol" href="{{ route('login') }}">Kembali ke halaman login</a>
    </div>

    <script>
        (function () {
            var kode = (window.location.hash || '').replace(/^#/, '');

            // Buang kode dari address bar & riwayat browser (kode sekali pakai, jangan sampai tersimpan).
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, '', window.location.pathname + window.location.search);
            }

            function gagal(teks) {
                document.getElementById('kartu').className = 'kartu gagal';
                document.getElementById('judul').textContent = 'Login gagal';
                document.getElementById('pesan').textContent = teks;
            }

            if (!/^[A-Za-z0-9]{64}$/.test(kode)) {
                gagal('Tautan login tidak lengkap. Silakan login ulang dari aplikasi.');
                return;
            }

            var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch(@json(route('mobile.auth.confirm', [], false)), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ code: kode })
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    return { status: res.status, data: data };
                });
            }).then(function (hasil) {
                if (hasil.status === 200 && hasil.data && hasil.data.redirect) {
                    window.location.replace(hasil.data.redirect);
                    return;
                }
                if (hasil.status === 419) {
                    gagal('Halaman kedaluwarsa. Silakan login ulang dari aplikasi.');
                    return;
                }
                gagal((hasil.data && hasil.data.message) || 'Login gagal. Silakan login ulang dari aplikasi.');
            }).catch(function () {
                // Tanpa coba-ulang otomatis: kode sekali pakai, coba-ulang hanya menambah beban server.
                gagal('Koneksi terputus. Silakan login ulang dari aplikasi.');
            });
        })();
    </script>
</body>
</html>
