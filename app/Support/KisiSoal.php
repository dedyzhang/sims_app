<?php

namespace App\Support;

use App\Models\BankSoal;
use App\Models\Ngajar;
use App\Models\PerangkatKisi;
use App\Models\PerangkatKisiSoal;
use App\Models\PerangkatOnline;
use App\Models\Ujian;
use App\Models\UjianSoal;
use App\Models\User;
use Illuminate\Support\Collection;

/** Menyalin soal ujian / bank soal ke kisi-kisi, dan menyusun datanya untuk halaman editor. */
final class KisiSoal
{
    /**
     * Ujian milik guru ini sendiri, semua mapel dan tingkat; yang semapel dan setingkat di atas.
     * Sengaja lebih ketat dari UjianPolicy::manage(): Kurikulum/admin dan rekan yang mengajar kelas
     * sama tetap tidak bisa mengambil soal guru lain. @return Collection<int, Ujian>
     */
    public static function ujian(PerangkatOnline $p, User $user): Collection
    {
        $guru = $user->guru;
        if (! $guru || ! ModulAktif::aktif('ujian')) {
            return collect();
        }
        $ngajar = Ngajar::where('id_guru', $guru->uuid)->get(['id_pelajaran', 'id_kelas'])->groupBy('id_pelajaran');

        return Ujian::with(['pelajaran', 'kelas.kelas'])->withCount('soal')->has('soal')
            ->where(function ($q) use ($user, $guru, $ngajar) {
                $q->whereHas('kelas', fn ($k) => $k->where('id_guru_pengampu', $guru->uuid))
                    // Pengelola ujian sering membuatkan ujian guru lain; itu bukan soalnya sendiri.
                    ->orWhere(fn ($b) => $b->where('created_by', $user->uuid)->when($user->canAccess('manage_ujian'),
                        fn ($x) => $x->whereDoesntHave('kelas', fn ($k) => $k->whereNotNull('id_guru_pengampu')->where('id_guru_pengampu', '!=', $guru->uuid))));
                // Ujian lama belum menyimpan pengampu: ikut data mengajar.
                foreach ($ngajar as $mapel => $kelas) {
                    $q->orWhere(fn ($b) => $b->where('id_pelajaran', $mapel)
                        ->whereHas('kelas', fn ($k) => $k->whereNull('id_guru_pengampu')->whereIn('id_kelas', $kelas->pluck('id_kelas'))));
                }
            })
            ->latest()->limit(200)->get()
            ->sortBy(fn ($u) => [$u->id_pelajaran === $p->id_pelajaran ? 0 : 1, (string) $u->pelajaran?->nama, $u->kelas->contains(fn ($k) => (int) $k->kelas?->tingkat === (int) $p->tingkat) ? 0 : 1])
            ->values();
    }

    /** @return Collection<int, UjianSoal|BankSoal> */
    public static function soal(PerangkatOnline $p, User $user, string $sumber, ?string $id): Collection
    {
        if ($sumber === 'bank') {
            abort_unless(ModulAktif::aktif('ujian') && $user->can('viewPelajaran', [BankSoal::class, $p->id_pelajaran]), 403, 'Bank soal ini bukan untuk mapel Anda.');

            return BankSoal::with('opsi')->where('id_pelajaran', $p->id_pelajaran)->orderBy('urutan')->get();
        }
        $u = self::ujian($p, $user)->firstWhere('uuid', $id);
        abort_unless($u, 403, 'Ujian ini tidak bisa diambil soalnya.');

        return $u->soal()->with('opsi')->get();
    }

    /** Isi soal + kunci yang disalin. @return array{tipe: string, soal: array, kunci: string} */
    public static function salin(UjianSoal|BankSoal $s): array
    {
        $isi = ['teks' => RichText::clean($s->teks_soal)];
        $kunci = '';
        if ($s->tipe === 'match') {
            $pasang = collect($s->meta['pairs'] ?? [])->map(fn ($x) => [RichText::clean($x['left'] ?? $x['kiri'] ?? ''), RichText::clean($x['right'] ?? $x['kanan'] ?? '')])
                ->filter(fn ($x) => $x[0] !== '' || $x[1] !== '')->values();
            // Kolom kanan diacak tetap (hasilnya selalu sama), supaya lembar soal tidak membocorkan pasangannya.
            $acak = $pasang->keys()->sortBy(fn ($i) => md5($s->uuid.$i))->values();
            if ($acak->count() > 1 && $acak->all() === $pasang->keys()->all()) {
                $acak->push($acak->shift());
            }
            $isi += ['kiri' => $pasang->pluck(0)->all(), 'kanan' => $acak->map(fn ($i) => $pasang[$i][1])->all()];
            $kunci = $pasang->keys()->map(fn ($i) => ($i + 1).'-'.self::huruf($acak->search($i), true))->implode(', ');
        } elseif ($s->tipe === 'essay') {
            $kunci = self::polos($s->meta['kunci_jawaban'] ?? '');
        } else {
            $opsi = $s->opsi->filter(fn ($o) => $o->teks_opsi !== null)->values();
            $isi['opsi'] = $opsi->map(fn ($o) => RichText::clean($o->teks_opsi))->all();
            $benar = $opsi->filter(fn ($o) => $o->is_benar);
            $kunci = $s->tipe === 'true_false' ? self::polos($benar->first()?->teks_opsi) : $benar->keys()->map(fn ($i) => self::huruf($i))->implode(', ');
        }

        return ['tipe' => $s->tipe, 'soal' => $isi, 'kunci' => $kunci];
    }

    /** Cuplikan satu baris; antarparagraf diberi spasi supaya katanya tidak menempel. */
    public static function ringkas(?string $html, int $maks): string
    {
        return RichText::snippet((string) preg_replace('~<(?:br|/p|/div|/li|/h[1-6]|/t[dhr])\b[^>]*>~i', '$0 ', (string) $html), $maks);
    }

    public static function huruf(int $i, bool $kecil = false): string
    {
        return chr(($kecil ? 97 : 65) + $i % 26);
    }

    /** Kunci esai ditulis di kotak teks biasa, jadi ganti barisnya dipertahankan. */
    private static function polos(?string $t): string
    {
        $t = (string) $t;

        return trim($t !== strip_tags($t) ? RichText::toPlainText($t) : $t);
    }

    /** Soal tulisan guru: teks polos menjadi HTML aman. */
    public static function tulisan(string $teks): array
    {
        return ['teks' => nl2br(e($teks), false), 'asli' => $teks];
    }

    /** Satu kisi-kisi berikut soalnya untuk editor. $soal = hasil isiSoal() bila sudah dibaca. */
    public static function data(PerangkatKisi $kisi, ?Collection $soal = null): array
    {
        return [
            'soal' => ($soal ?? $kisi->isiSoal())->map(fn (PerangkatKisiSoal $s) => [
                'id' => $s->uuid,
                'tipe' => $s->tipe,
                'bentuk' => $s->bentuk(),
                'ringkas' => self::ringkas($s->soal['teks'] ?? '', 140),
                'isi' => $s->soal,
                'kunci' => (string) $s->kunci,
                'tulisan' => $s->sumber === 'manual',
                'tp' => $s->tp?->uuid,
                'indikator' => (string) $s->indikator,
                'level' => $s->level,
                'ai' => $s->saran_ai,
                'lengkap' => $kisi->status === 'disahkan' || $s->lengkap(),
            ])->all(),
        ];
    }
}
