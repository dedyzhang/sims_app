<?php

namespace App\Models;

use App\Models\Concerns\BisaDiajukan;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Satu penilaian (kisi-kisi + lembar soalnya) dalam perangkat ajar online; diajukan dan disahkan sendiri. */
class PerangkatKisi extends Model
{
    use BisaDiajukan, HasUuids;

    /** Daftar jenis penilaian sesuai format sekolah. */
    public const JENIS = ['Asesmen Sumatif', 'Asesmen Formatif', 'Asesmen Akhir Semester (PAS)', 'Sumatif Akhir Semester (SAS)', 'Asesmen Sumatif Akhir Jenjang (ASAJ)'];

    protected $table = 'perangkat_kisi';

    protected $primaryKey = 'uuid';

    protected $fillable = ['id_perangkat', 'semester', 'jenis_penilaian', 'alokasi_waktu', 'urutan'];

    protected $attributes = ['status' => 'draf'];

    protected $casts = ['semester' => 'integer', 'urutan' => 'integer', 'arsip' => 'array', 'diajukan_pada' => 'datetime', 'disahkan_pada' => 'datetime'];

    public function soal(): HasMany
    {
        return $this->hasMany(PerangkatKisiSoal::class, 'id_kisi', 'uuid')->orderBy('urutan')->orderBy('uuid');
    }

    public function perangkat(): BelongsTo
    {
        return $this->belongsTo(PerangkatOnline::class, 'id_perangkat', 'uuid');
    }

    public function bolehDilihat(User $u, PerangkatOnline $p): bool
    {
        return $p->dimiliki($u) || ($this->sudahDiajukan() && PerangkatOnline::pemeriksa($u));
    }

    /** Yang masih kurang untuk diajukan; kosong = siap. */
    public function kurang(): string
    {
        $n = $this->soal()->count();
        $belum = $this->soal()->belumLengkap()->count();
        $saran = $this->soal()->where('saran_ai', true)->count();

        return match (true) {
            $n === 0 => 'Belum ada soal',
            $belum > 0 => "$belum dari $n soal belum lengkap",
            $saran > 0 => "$saran saran AI belum Anda periksa",
            default => '',
        };
    }

    /** Soal beserta tujuannya. Setelah disahkan, tujuannya dari arsip: perangkatnya bisa saja dibuka kembali lalu diubah. */
    public function isiSoal(): Collection
    {
        // Sudah dimuat sekaligus untuk semua kisi-kisi saat mencetak.
        $soal = $this->relationLoaded('soal') ? $this->soal : $this->soal()->with('tp.materi')->get();
        foreach ($this->status === 'disahkan' ? $soal : [] as $s) {
            if ($t = $this->arsip['tp'][$s->uuid] ?? null) {
                $tp = (new PerangkatTp)->forceFill(['uuid' => $t['id'], 'elemen' => $t['elemen'], 'tujuan' => $t['tujuan']]);
                $s->setRelation('tp', $tp->setRelation('materi', (new PerangkatMateri)->forceFill(['nama' => $t['materi']])));
            }
        }

        return $soal;
    }

    /** @return Collection<string, string> nama elemen => teks CP */
    public function teksCp(PerangkatOnline $p): Collection
    {
        return collect($this->status === 'disahkan' && isset($this->arsip['cp']) ? $this->arsip['cp'] : array_column($p->cp ?? [], 'teks', 'nama'));
    }

    /** Yang dibekukan saat disahkan. @param array<string, string> $kode uuid TP => kode */
    public function bekukan(PerangkatOnline $p, array $kode): array
    {
        $soal = $this->soal()->with('tp.materi')->get()->filter(fn ($s) => $s->tp);

        return [
            'tp' => $soal->mapWithKeys(fn ($s) => [$s->uuid => [
                'id' => $s->id_tp, 'kode' => $kode[$s->id_tp] ?? '', 'elemen' => (string) $s->tp->elemen, 'tujuan' => (string) $s->tp->tujuan, 'materi' => (string) $s->tp->materi?->nama,
            ]])->all(),
            'cp' => $this->teksCp($p)->only($soal->map(fn ($s) => (string) $s->tp->elemen)->unique()->all())->all(),
        ];
    }
}
