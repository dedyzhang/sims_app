<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserPreference extends Model
{
    use HasFactory;

    /** Kunci tetap sama dengan preferensi tersimpan, wallpaper, dan ikon. */
    public const DASHBOARD_THEME_LABELS = [
        'windows11' => 'Kelas Cerah',
        'macos' => 'Ruang Kreatif',
        'fluent' => 'Studio Fokus',
        'macos-minimal' => 'Taman Literasi',
        'bento' => 'Perpustakaan Hangat',
    ];

    protected $fillable = [
        'user_uuid', 'primary_color', 'secondary_color', 'accent_color',
        'sidebar_style', 'sidebar_bg', 'sidebar_text',
        'theme_mode', 'motif', 'ui_style', 'dashboard_theme', 'font_size', 'compact_mode', 'dashboard_widgets',
        'dashboard_layout', 'dashboard_hidden', 'menu_tampilan',
    ];

    /** Cara tampil panel Menu dashboard HP; null di database = 'favorit'. */
    public const MENU_TAMPILAN = ['folder', 'favorit', 'semua'];

    /**
     * Urutan kanonik blok dashboard (default sebelum di-drag).
     * Blok yang tak dirender lagi (quicklinks, guru_agenda, piket_guru_tidak_hadir, kesiswaan_pending,
     * kesiswaan_absensi, kurikulum_agenda) tetap di daftar agar simpan tata letak dari halaman lama
     * yang masih terbuka tidak ditolak validasi. Siapa melihat apa: App\Support\DashboardPanel.
     */
    public const DASHBOARD_BLOCKS = [
        'ringkasan_siswa', 'ringkasan_guru', 'ringkasan_kelas', 'ringkasan_tahun',
        'presensi_hadir', 'presensi_terlambat', 'presensi_tidak_hadir', 'presensi_belum',
        'sarpras_aset', 'sarpras_kerusakan', 'sarpras_peminjaman', 'sarpras_pengadaan',
        'recent_tingkat', 'recent_komposisi', 'sebaran', 'quicklinks',
        'siswa_jadwal', 'siswa_absensi', 'siswa_poin', 'siswa_podium',
        'guru_jadwal', 'guru_presensi', 'guru_agenda', 'piket_guru_tidak_hadir',
        'kesiswaan_pending', 'kesiswaan_absensi',
        'kurikulum_agenda',
        'guru_hari_ini', 'guru_kehadiran', 'guru_kelas', 'ringkasan_sekolah', 'tindak_lanjut',
        'kesiswaan_hari_ini', 'sarpras_panel', 'siswa_hari_ini',
    ];

    protected function casts(): array
    {
        return [
            'compact_mode'       => 'boolean',
            'dashboard_widgets'  => 'array',
            'dashboard_layout'   => 'array',
            'dashboard_hidden'   => 'array',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_uuid', 'uuid');
    }

    protected static function booted(): void
    {
        static::saved(function (self $pref) {
            if (request()->hasSession()) {
                request()->session()->forget('user_pref_' . $pref->user_uuid);
            }
        });

        static::deleted(function (self $pref) {
            if (request()->hasSession()) {
                request()->session()->forget('user_pref_' . $pref->user_uuid);
            }
        });
    }

    public static function defaults(): array
    {
        return [
            'primary_color'     => '#2563eb',
            'secondary_color'   => '#3b82f6',
            'accent_color'      => '#f59e0b',
            'sidebar_style'     => 'default',
            'sidebar_bg'        => '#ffffff',
            'sidebar_text'      => '#475569',
            'theme_mode'        => 'light',
            'motif'             => 'minimal',
            'ui_style'          => 'soft',
            'dashboard_theme'   => 'windows11',
            'font_size'         => 'md',
            'compact_mode'      => false,
            'dashboard_widgets' => ['stats', 'calendar', 'jadwal', 'pengumuman'],
        ];
    }
}
