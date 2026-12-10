<?php

namespace App\Support;

use App\Models\Setting;

/** Data halaman publik /kebijakan-privasi dan /hapus-data (isi kontak dari config/privasi.php). */
class HalamanLegal
{
    public static function data(): array
    {
        try {
            $namaSekolah = Setting::get('nama_sekolah', 'sekolah') ?: 'sekolah';
        } catch (\Throwable) {
            $namaSekolah = 'sekolah';
        }

        $p = config('privasi');
        $kontak = collect([
            $p['email'] ? 'email <a href="mailto:' . e($p['email']) . '">' . e($p['email']) . '</a>' : null,
            $p['whatsapp'] ? 'WhatsApp ' . e($p['whatsapp']) : null,
        ])->filter()->push('Tata Usaha ' . e($namaSekolah))->implode(', atau ');

        return [
            'namaSekolah' => $namaSekolah,
            'p' => $p,
            // Kosong -> nama umum dari nama sekolah, agar kode yang sama aman untuk setiap sekolah.
            'namaAplikasi' => $p['nama_aplikasi'] ?: 'SIMS ' . $namaSekolah,
            'pengelola' => $p['pengelola'] ?: 'penyelenggara ' . $namaSekolah,
            // Sudah di-escape per bagian; dirender dengan {!! !!}.
            'kontak' => $kontak,
        ];
    }
}
