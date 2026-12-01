<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Berita Acara &amp; Daftar Hadir — {{ $ruangan->nama }}</title>
    {{-- Satu PDF 2 halaman: Berita Acara lalu Daftar Hadir (UjianRekapController::cetakRuangBa).
         Gaya kedua dokumen sama dgn cetakan aslinya (cetakBulkBa / cetakBulkDh), tapi DIBATASI per
         bagian (.dok-ba / .dok-dh) krn keduanya memakai nama kelas yg sama (.ttd, .judul) dgn
         tampilan berbeda. dompdf: width .page = lebar KONTEN (170mm), bukan 210mm. --}}
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Times New Roman", Georgia, serif; color: #000; margin: 0; }
        .page { width: 170mm; padding: 8mm 20mm 18mm; background: #fff; } /* atas 8mm (dulu 18mm): kop surat tak terlalu turun — permintaan FL 01-12-2026 */

        .kop { border-bottom: 3.5px double #000; padding-bottom: 8px; margin-bottom: 4mm; }
        .kop table { width: 100%; border-collapse: collapse; }
        .kop td { vertical-align: middle; }
        .kop .logo-cell { width: 85px; text-align: center; vertical-align: middle; }
        .kop .logo-cell img { width: 80px; height: 80px; max-width: 80px; max-height: 80px; object-fit: contain; }
        .kop .ident-cell { text-align: center; }
        .kop .ident-cell p, .kop .ident-cell h1, .kop .ident-cell h2 { margin: 1px 0; line-height: 1.25; }

        /* ===== Berita Acara ===== */
        .dok-ba { font-size: 13px; }
        .dok-ba .judul { text-align: center; margin: 3mm 0 6mm; }
        .dok-ba .judul .t1 { font-size: 17px; font-weight: 700; letter-spacing: .5px; margin: 0; text-decoration: underline; }
        .dok-ba .judul .t2 { font-size: 14px; font-weight: 700; margin: 3px 0 0; }
        .dok-ba .judul .t3 { font-size: 13px; margin: 2px 0 0; }
        .dok-ba .judul .t4 { font-size: 13px; margin: 2px 0 0; }
        .dok-ba .narasi { text-align: justify; line-height: 1.6; margin-bottom: 6mm; }
        .dok-ba table.fields { width: 100%; border-collapse: collapse; margin-bottom: 6mm; font-size: 13px; }
        .dok-ba table.fields td { padding: 2.5px 0; vertical-align: top; }
        .dok-ba table.fields .lbl { width: 46mm; }
        .dok-ba table.fields .colon { width: 5mm; }
        .dok-ba .catatan-title { font-weight: 700; margin-bottom: 2mm; }
        .dok-ba .catatan-box { border: 1px solid #000; min-height: 20mm; padding: 3mm; margin-bottom: 8mm; white-space: pre-line; line-height: 1.5; }
        .dok-ba .ttd-heading { margin-bottom: 6mm; }
        .dok-ba table.ttd { width: 100%; border-collapse: collapse; }
        .dok-ba table.ttd td { width: 50%; text-align: center; vertical-align: top; }
        .dok-ba table.ttd .peran { margin: 0 0 16mm; }
        .dok-ba table.ttd .nm { font-weight: 700; text-decoration: underline; margin: 0; }
        .dok-ba table.ttd .nik { margin: 2px 0 0; }

        /* ===== Daftar Hadir ===== */
        .dok-dh { font-size: 12.5px; }
        .dok-dh .judul { text-align: center; margin: 3mm 0 6mm; }
        .dok-dh .judul .t1 { font-size: 16px; font-weight: 700; letter-spacing: .5px; margin: 0; text-decoration: underline; }
        .dok-dh .judul .t2 { font-size: 13px; margin: 3px 0 0; }
        .dok-dh table.info { width: 100%; border-collapse: collapse; margin-bottom: 5mm; font-size: 12.5px; }
        .dok-dh table.info td { padding: 1.5px 0; }
        .dok-dh table.info .lbl { width: 40mm; }
        .dok-dh table.info .colon { width: 5mm; }
        .dok-dh table.roster { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 12px; }
        .dok-dh table.roster th, .dok-dh table.roster td { border: 1px solid #000; padding: 3px 6px; vertical-align: middle; }
        .dok-dh table.roster th { background: #e5e5e5 !important; font-weight: 700; text-align: center; }
        .dok-dh .no { width: 8%; text-align: center; }
        .dok-dh .nis { width: 16%; text-align: center; }
        .dok-dh .kls { width: 12%; text-align: center; }
        .dok-dh .status { width: 14%; text-align: center; }
        .dok-dh .ket { width: 20%; }
        .dok-dh .ttd-heading { margin: 10mm 0 8mm; text-align: right; }
        .dok-dh .ttd { text-align: right; }
        .dok-dh .ttd .peran { margin: 0 0 20mm; }
        .dok-dh .ttd .nm { font-weight: 700; text-decoration: underline; margin: 0; }

        @page { size: A4; margin: 0; }
        .page-wrapper { page-break-after: always; }
        .page-wrapper:last-child { page-break-after: auto; }
    </style>
</head>
<body>
    <div class="page-wrapper dok-ba">
        @include('ujian.ruangan._beritaAcaraBody')
    </div>
    <div class="page-wrapper dok-dh">
        @include('ujian.ruangan._hadirBody')
    </div>
</body>
</html>
