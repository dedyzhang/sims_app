<?php

namespace App\Support;

use App\Models\PerangkatMateri;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Models\RpmDigital;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Isi RPM per materi: salinan data Perangkat Ajar + kegiatan per pertemuan.
 *
 * susunan: ['sumber' => salinan perangkat, 'lewat' => uuid TP yang sengaja tidak dipilih, 'per' => JP per pertemuan,
 *           'catatan' => pesan untuk AI, 'persiapan' => [...], 'asesmen' => [...], 'lampiran' => teks soal,
 *           'berkas' => list<['id', 'nama', 'jenis' => pdf|gambar, ...]> unggahan guru (RPM lama belum punya keduanya),
 *           'pertemuan' => list<['jp', 'tp' => list<uuid>, ...LANGKAH]>]
 */
final class RpmSusun
{
    public const LANGKAH = ['awal' => 'Awal', 'memahami' => 'Memahami', 'mengaplikasi' => 'Mengaplikasi', 'merefleksi' => 'Merefleksi', 'penutup' => 'Penutup'];

    public const PERSIAPAN = [
        'metode' => 'Praktik pedagogis', 'media' => 'Pemanfaatan digital', 'murid' => 'Peserta didik', 'topik' => 'Topik pembelajaran',
        'lintas' => 'Lintas disiplin ilmu', 'kemitraan' => 'Kemitraan pembelajaran', 'lingkungan' => 'Lingkungan pembelajaran',
    ];

    public const ASESMEN = ['awal' => 'Awal pembelajaran', 'proses' => 'Selama proses', 'akhir' => 'Akhir pembelajaran'];

    /** Soal yang dicetak sebagai lampiran. Boleh kosong, jadi tidak ikut dihitung sebagai kekurangan. */
    public const LAMPIRAN = ['awal' => 'Soal asesmen awal', 'akhir' => 'Soal asesmen akhir'];

    /** Batas berkas unggahan guru per RPM. */
    public const BERKAS_MAKS = 5;

    public const BERKAS_MB = 8;

    public const BERKAS_HALAMAN = 30;

    /** Delapan dimensi profil lulusan. */
    public const PROFIL = [
        1 => 'Keimanan dan ketakwaan', 'Kewargaan', 'Penalaran kritis', 'Kreativitas', 'Kolaborasi', 'Kemandirian', 'Kesehatan', 'Komunikasi',
    ];

    /** TP yang bisa dibuatkan RPM: sudah ada tujuan dan jam pelajarannya. */
    public static function siap(PerangkatTp $t): bool
    {
        return trim((string) $t->tujuan) !== '' && $t->jp > 0;
    }

    /** Jam mengajar di atas 3 JP seminggu hampir selalu dibagi beberapa hari. */
    public static function perAwal(PerangkatOnline $p): int
    {
        return match (true) {
            $p->jp_per_minggu === 4 => 2,
            default => max(1, min(3, $p->jp_per_minggu)),
        };
    }

    /**
     * Salinan data perangkat yang dipakai RPM. Hanya TP yang siap dan dipilih.
     *
     * @param  list<string>  $ids
     * @param  array<string, string>  $kode
     */
    public static function sumber(PerangkatOnline $p, PerangkatMateri $m, array $ids, array $kode): array
    {
        $tp = $m->tp->filter(fn ($t) => self::siap($t) && in_array($t->uuid, $ids, true))->values();
        $elemen = $tp->pluck('elemen')->filter()->unique()->all();

        return [
            'materi' => trim($m->nama),
            'semester' => $m->semester,
            'tahun' => $p->tahun,
            'tingkat' => $p->tingkat,
            'mapel' => (string) $p->pelajaran?->nama,
            'sumatif' => $p->sumatif($m->uuid),
            'cp' => array_values(array_map(fn ($e) => ['nama' => (string) $e['nama'], 'teks' => (string) ($e['teks'] ?? '')], array_filter($p->cp ?? [], fn ($e) => in_array($e['nama'], $elemen, true)))),
            'tp' => $tp->map(fn ($t) => ['id' => $t->uuid, 'kode' => $kode[$t->uuid] ?? '', 'elemen' => (string) $t->elemen, 'tujuan' => trim((string) $t->tujuan), 'jp' => $t->jp, 'kktp' => $t->kriteria()])->all(),
        ];
    }

    /** Bagi JP tiap tujuan berurutan ke pertemuan. @return list<array{jp: int, tp: list<string>}> */
    public static function bagi(array $tp, int $per): array
    {
        $out = [];
        $sisa = 0;
        foreach ($tp as $t) {
            for ($jp = (int) $t['jp']; $jp > 0; $jp -= $ambil) {
                if ($sisa === 0) {
                    $out[] = ['jp' => 0, 'tp' => []];
                    $sisa = $per;
                }
                $z = array_key_last($out);
                $ambil = min($jp, $sisa);
                $out[$z]['jp'] += $ambil;
                $out[$z]['tp'][] = $t['id'];
                $sisa -= $ambil;
            }
        }

        return $out;
    }

    /**
     * Susunan baru atau penataan ulang. Kegiatan lama mengikuti tujuannya ke pertemuan yang baru.
     *
     * @return array{0: array, 1: int} susunan dan jumlah pertemuan berisi yang tidak kebagian tempat
     */
    public static function susun(array $sumber, array $lewat, int $per, string $catatan, array $lama = []): array
    {
        $kosong = array_fill_keys(array_keys(self::LANGKAH), '');
        $sisa = $lama['pertemuan'] ?? [];
        $pertemuan = [];
        foreach (self::bagi($sumber['tp'], $per) as $x) {
            $isi = $kosong;
            foreach ($sisa as $i => $l) {
                if (array_intersect($l['tp'], $x['tp'])) {
                    $isi = array_intersect_key($l, $kosong) + $kosong;
                    unset($sisa[$i]);
                    break;
                }
            }
            $pertemuan[] = $x + $isi;
        }

        return [[
            'sumber' => $sumber,
            'lewat' => array_values($lewat),
            'per' => $per,
            'catatan' => $catatan,
            'persiapan' => ($lama['persiapan'] ?? []) + ['profil' => []] + array_fill_keys(array_keys(self::PERSIAPAN), ''),
            'asesmen' => ($lama['asesmen'] ?? []) + ['awal' => '', 'proses' => '', 'akhir' => $sumber['sumatif'] > 0 ? "Penilaian sumatif materi {$sumber['materi']} ({$sumber['sumatif']} JP), dinilai dengan kriteria ketercapaian tujuan." : ''],
            'lampiran' => $lama['lampiran'] ?? self::lampiranKosong(),
            'berkas' => $lama['berkas'] ?? [],
            'pertemuan' => $pertemuan,
        ], count(array_filter($sisa, fn ($l) => trim(implode('', array_intersect_key($l, $kosong))) !== ''))];
    }

    public static function lengkap(array $pertemuan): bool
    {
        foreach (self::LANGKAH as $k => $_) {
            if (trim((string) $pertemuan[$k]) === '') {
                return false;
            }
        }

        return true;
    }

    /** @return array{pertemuan: int, persiapan: bool, asesmen: bool, ada: bool} yang belum diisi */
    public static function kurang(array $s): array
    {
        $r = [
            'pertemuan' => count(array_filter($s['pertemuan'], fn ($x) => ! self::lengkap($x))),
            // Selebihnya isian tambahan yang boleh kosong.
            'persiapan' => $s['persiapan']['profil'] === [] || trim($s['persiapan']['metode']) === '' || trim($s['persiapan']['media']) === '',
            'asesmen' => in_array('', array_map('trim', array_intersect_key($s['asesmen'], self::ASESMEN)), true),
        ];

        return $r + ['ada' => $r['pertemuan'] > 0 || $r['persiapan'] || $r['asesmen']];
    }

    public static function folderBerkas(string $rpm): string
    {
        return "rpm-lampiran/$rpm";
    }

    public static function pathBerkas(string $rpm, array $b): string
    {
        return self::folderBerkas($rpm).'/'.$b['id'].($b['jenis'] === 'pdf' ? '.pdf' : '.jpg');
    }

    /** @return array<string, string> */
    private static function lampiranKosong(): array
    {
        return array_fill_keys(array_keys(self::LAMPIRAN), '');
    }

    public static function versi(array $s): string
    {
        return md5((string) json_encode($s));
    }

    /** Yang dikirim ke halaman setiap kali isinya berubah. */
    public static function data(array $s): array
    {
        return ['susunan' => $s + ['lampiran' => self::lampiranKosong(), 'berkas' => []], 'versi' => self::versi($s), 'kurang' => self::kurang($s)];
    }

    /** Bagian perangkat yang sudah berbeda dari salinan di RPM. @return list<string> */
    public static function beda(array $s, ?PerangkatOnline $p, ?PerangkatMateri $m, array $kode): array
    {
        if (! $p || ! $m) {
            return [];
        }
        $lama = $s['sumber'];
        // TP yang ditambahkan setelah RPM dibuat ikut dihitung; yang sengaja dilewati tidak.
        $kini = self::sumber($p, $m, $m->tp->pluck('uuid')->diff($s['lewat'])->all(), $kode);
        $kolom = fn (array $x, string $k) => array_column($x['tp'], $k, 'id');
        $out = [];
        foreach (['tujuan' => 'tujuan', 'jp' => 'jam pelajaran', 'kktp' => 'kriteria', 'elemen' => 'elemen', 'kode' => 'kode tujuan'] as $k => $nama) {
            if (array_values($kolom($lama, $k)) !== array_values($kolom($kini, $k))) {
                $out[] = $nama;
            }
        }
        foreach (['materi' => 'nama materi', 'semester' => 'semester', 'sumatif' => 'jam sumatif', 'cp' => 'capaian pembelajaran', 'mapel' => 'nama mapel'] as $k => $nama) {
            if ($lama[$k] != $kini[$k]) {
                $out[] = $nama;
            }
        }

        return $out;
    }

    /** Kolom rpm_digitals yang mengikuti susunan, supaya daftar dan pencarian tetap jalan. */
    public static function kolom(array $s): array
    {
        $x = $s['sumber'];
        $romawi = PerangkatOnline::ROMAWI[$x['tingkat']] ?? (string) $x['tingkat'];

        return [
            'title' => Str::limit("RPM {$x['mapel']} kelas {$romawi}: {$x['materi']}", 250),
            'mapel' => Str::limit($x['mapel'], 250),
            'kelas' => $romawi,
            'semester' => $x['semester'] === 1 ? '1 (Ganjil)' : '2 (Genap)',
            'alokasi_waktu' => array_sum(array_column($x['tp'], 'jp')).' JP ('.count($s['pertemuan']).' pertemuan)',
            'topik' => $x['materi'],
            'content' => self::teks($s),
            'susunan' => $s,
        ];
    }

    /** Bentuk teks biasa, untuk kolom content yang wajib terisi. */
    private static function teks(array $s): string
    {
        $b = ['RENCANA PEMBELAJARAN MENDALAM', 'Materi: '.$s['sumber']['materi'], 'Tujuan Pembelajaran:'];
        foreach ($s['sumber']['tp'] as $i => $t) {
            $b[] = ($i + 1).'. '.$t['tujuan'];
        }
        foreach ($s['pertemuan'] as $i => $x) {
            $b[] = 'Pertemuan '.($i + 1)." ({$x['jp']} JP)";
            foreach (self::LANGKAH as $k => $nama) {
                $b[] = $nama.': '.$x[$k];
            }
        }

        return implode("\n", $b);
    }

    /** Lama 1 JP di SD, SMP, dan SMA. */
    public static function menit(int $tingkat): int
    {
        return $tingkat <= 6 ? 35 : ($tingkat <= 9 ? 40 : 45);
    }

    /** Beberapa baris = beberapa langkah, diberi nomor. */
    public static function bernomor(string $teks): string
    {
        $l = self::baris($teks);

        return count($l) < 2 ? ($l[0] ?? '') : implode("\n", array_map(fn ($x, $i) => ($i + 1).'. '.$x, $l, array_keys($l)));
    }

    /** @return list<string> */
    public static function baris(string $teks): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", $teks)), fn ($x) => $x !== ''));
    }

    /** RPM milik perangkat ini, per uuid materi. @return \Illuminate\Support\Collection<string, RpmDigital> */
    public static function perMateri(PerangkatOnline $p): Collection
    {
        return RpmDigital::where('id_perangkat', $p->uuid)->whereNotNull('id_materi')->get(['uuid', 'id_materi', 'susunan'])->keyBy('id_materi');
    }
}
