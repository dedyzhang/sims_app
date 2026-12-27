<?php

namespace App\Models;

use App\Models\Concerns\BisaDiajukan;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perangkat ajar yang disusun di aplikasi: satu per guru + mapel + tingkat + tahun pelajaran.
 * Beda dari PerangkatAjar (jenis dokumen) & PerangkatAjarGuru (unggahan PDF).
 */
class PerangkatOnline extends Model
{
    use BisaDiajukan, HasUuids;

    public const STATUS = ['draf' => 'Draf', 'diajukan' => 'Menunggu Kurikulum', 'revisi' => 'Perlu diperbaiki', 'disahkan' => 'Disahkan'];

    protected $table = 'perangkat_ajar';

    protected $primaryKey = 'uuid';

    protected $fillable = ['id_guru', 'id_pelajaran', 'tingkat', 'tahun', 'jp_per_minggu', 'jp_penilaian', 'cp', 'prosem', 'tempat_tanggal'];

    protected $attributes = ['status' => 'draf'];

    protected function casts(): array
    {
        return [
            'tingkat' => 'integer',
            'jp_per_minggu' => 'integer',
            'jp_penilaian' => 'array', // uuid materi => JP penilaian sumatif di akhir materi itu
            'cp' => 'array',      // list: [{nama, teks, kode?}] sesuai urutan elemen; kode hanya bila diganti guru
            'prosem' => 'array',  // "kunciBaris|senin" => JP, hanya sel yang diubah guru
            'arsip' => 'array',   // keadaan saat disahkan: minggu, kkm, kepala, pengesah
            'diajukan_pada' => 'datetime',
            'disahkan_pada' => 'datetime',
        ];
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(Guru::class, 'id_guru', 'uuid');
    }

    public function pelajaran(): BelongsTo
    {
        return $this->belongsTo(Pelajaran::class, 'id_pelajaran', 'uuid');
    }

    public function materi(): HasMany
    {
        return $this->hasMany(PerangkatMateri::class, 'id_perangkat', 'uuid')->orderBy('semester')->orderBy('urutan');
    }

    public function kisi(): HasMany
    {
        return $this->hasMany(PerangkatKisi::class, 'id_perangkat', 'uuid')->orderBy('semester')->orderBy('urutan');
    }

    /** Eager load kisi-kisi berikut jumlah soalnya, tanpa memuat isi soal. $ringkas = tanpa arsip, untuk daftar. */
    public static function muatKisi(bool $ringkas = false): array
    {
        return ['kisi' => fn ($q) => $q->select($ringkas ? ['uuid', 'id_perangkat', 'semester', 'urutan', 'status'] : ['*'])->withCount(['soal', 'soal as belum_count' => fn ($s) => $s->belumLengkap(), 'soal as saran_count' => fn ($s) => $s->where('saran_ai', true)])];
    }

    /** Kurikulum memeriksa dan mengesahkan; kepala sekolah melihat. */
    public static function pemeriksa(User $u): bool
    {
        return $u->access === 'kepala' || $u->canAccess('sahkan_perangkat');
    }

    public function dimiliki(User $u): bool
    {
        return $u->guru !== null && $u->guru->uuid === $this->id_guru;
    }

    /**
     * Draf dan yang sedang diperbaiki hanya terlihat oleh gurunya. Peran yang hanya memantau (manage_perangkat)
     * melihat dan mencetak yang sudah disahkan, tanpa kisi-kisi dan soal (lihat PerangkatKisi::bolehDilihat).
     */
    public function bolehDilihat(User $u): bool
    {
        return $this->dimiliki($u) || ($this->sudahDiajukan() && self::pemeriksa($u))
            || ($this->status === 'disahkan' && $u->canAccess('manage_perangkat'));
    }

    /** Tidak pernah milik sendiri. Perangkat milik Kurikulum boleh juga disahkan kepala sekolah. */
    public function bolehDisahkan(User $u): bool
    {
        if ($this->dimiliki($u)) {
            return false;
        }

        return $u->canAccess('sahkan_perangkat') || ($u->access === 'kepala' && $this->milikPengesah());
    }

    public function milikPengesah(): bool
    {
        return (bool) $this->guru?->user?->canAccess('sahkan_perangkat');
    }

    /** @return list<string> */
    public function namaElemen(): array
    {
        return array_values(array_filter(array_column($this->cp ?? [], 'nama')));
    }

    /** Singkatan kode TP yang diganti guru. @return array<string, string> nama elemen => singkatan */
    public function kodeElemen(): array
    {
        return array_filter(array_column($this->cp ?? [], 'kode', 'nama'));
    }

    /** JP penilaian sumatif di akhir satu materi. */
    public function sumatif(string $idMateri): int
    {
        return (int) ($this->jp_penilaian[$idMateri] ?? $this->sumatifAwal());
    }

    /** Nilai awal untuk materi yang jam sumatifnya belum diatur guru. */
    public function sumatifAwal(): int
    {
        return min(2, $this->jp_per_minggu);
    }

    public function romawi(): string
    {
        return self::ROMAWI[$this->tingkat] ?? (string) $this->tingkat;
    }

    public const ROMAWI = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
}
