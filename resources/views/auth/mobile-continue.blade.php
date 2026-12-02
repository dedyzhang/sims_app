<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Lanjutkan ke SIMS</title>
    <style nonce="{{ $nonce }}">
        body { margin: 0; padding: 24px; font: 1rem/1.55 system-ui, sans-serif; color: #17243c; background: #f1f5fa; }
        main { box-sizing: border-box; max-width: 28rem; margin: 8vh auto; padding: 24px; background: white; border: 1px solid #d9e3ef; border-radius: 18px; }
        h1 { margin: 0; font-size: 1.5rem; line-height: 1.2; }
        button { width: 100%; min-height: 48px; border: 0; border-radius: 12px; padding: 12px; font: inherit; font-weight: 600; color: white; background: #154780; }
        a { display: inline-block; padding-block: 10px; color: #154780; }
    </style>
</head>
<body>
<main>
    <h1>Lanjutkan ke SIMS</h1>
    @if (isset($accountHint))
        <p>Konfirmasi masuk untuk akun <strong>{{ $accountHint }}</strong> yang baru Anda gunakan di aplikasi Android.</p>
        <form method="POST" action="{{ route('mobile.auth.confirm', [], false) }}">
            @csrf
            <input type="hidden" name="code" value="{{ $code }}">
            <button type="submit">Lanjutkan ke Akun SIMS</button>
        </form>
    @elseif (isset($message))
        <p>{{ $message }}</p>
    @else
        <p id="status" role="status">Buka halaman ini dari aplikasi Android untuk melanjutkan.</p>
        <form id="mobile-preview" method="POST" action="{{ route('mobile.auth.preview', [], false) }}" hidden>
            @csrf
            <input id="login-code" type="hidden" name="code">
        </form>
        <script nonce="{{ $nonce }}">
            const code = location.hash.slice(1);
            history.replaceState(null, '', location.pathname);
            if (/^[A-Za-z0-9]{64}$/.test(code)) {
                document.getElementById('status').textContent = 'Memeriksa akun…';
                document.getElementById('login-code').value = code;
                document.getElementById('mobile-preview').submit();
            }
        </script>
    @endif
    <a href="{{ route('login', [], false) }}">Buka login SIMS di situs</a>
</main>
</body>
</html>
