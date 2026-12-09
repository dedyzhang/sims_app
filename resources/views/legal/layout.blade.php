<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="index, follow">
    <title>@yield('judul') — {{ $namaSekolah }}</title>
    <style>
        body { margin: 0; background: #f1f5f9; color: #1e293b; font: 16px/1.65 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 760px; margin: 0 auto; padding: 32px 20px 56px; }
        article { background: #fff; border-radius: 20px; padding: 28px 24px; box-shadow: 0 8px 30px rgba(15, 23, 42, .06); }
        h1 { font-size: 1.6rem; line-height: 1.3; margin: 0 0 4px; color: #17365e; }
        h2 { font-size: 1.1rem; margin: 28px 0 8px; color: #17365e; }
        .meta { color: #64748b; font-size: .9rem; margin: 0 0 20px; }
        table { width: 100%; border-collapse: collapse; font-size: .92rem; margin: 8px 0; }
        th, td { text-align: left; vertical-align: top; padding: 8px; border-bottom: 1px solid #e2e8f0; }
        th { background: #f8fafc; }
        a { color: #1d4ed8; }
        ul, ol { padding-left: 22px; }
        nav { margin-top: 24px; font-size: .9rem; display: flex; gap: 16px; flex-wrap: wrap; }
        @media (max-width: 560px) { table, tbody, tr, td, th { display: block; } thead { display: none; } td { border: 0; padding: 2px 0; } tr { border-bottom: 1px solid #e2e8f0; padding: 8px 0; } td:first-child { font-weight: 600; } }
    </style>
</head>
<body>
<main>
    <article>
        @yield('isi')
        <nav>
            <a href="{{ route('legal.privasi') }}">Kebijakan Privasi</a>
            <a href="{{ route('legal.hapus-data') }}">Permintaan Hapus Data</a>
            <a href="{{ route('login') }}">Masuk SIMS</a>
        </nav>
    </article>
</main>
</body>
</html>
