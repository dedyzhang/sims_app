<?php

namespace App\Http\Controllers;

use App\Models\Ngajar;
use App\Models\PerangkatKisi;
use App\Models\PerangkatOnline;
use App\Models\RolePermission;
use App\Models\User;
use App\Notifications\PerangkatAjarNotification;
use App\Support\MingguEfektif;
use App\Support\PerangkatCetak;
use App\Support\PerangkatHitung;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * Tahap akhir perangkat ajar, dan terpisah darinya tiap kisi-kisi: guru mengajukan, Kurikulum mengesahkan atau mengembalikan dengan catatan,
 * kepala sekolah melihat. Aturan siapa boleh apa ada di PerangkatOnline.
 */
class PerangkatPengesahanController extends Controller
{
    /** Kelompok di halaman daftar => judul. */
    public const KELOMPOK = ['diajukan' => 'Menunggu diperiksa', 'revisi' => 'Dikembalikan', 'disahkan' => 'Disahkan', 'belum' => 'Belum diajukan'];

    /** Seperlunya: baris guru dan pengguna memuat data wajah dan foto yang besar. */
    private const MUAT = ['guru:uuid,id_login,nama', 'guru.user:uuid,access', 'pelajaran:uuid,nama'];

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(PerangkatOnline::pemeriksa($user), 403, 'Halaman ini untuk Kurikulum dan kepala sekolah.');
        $kini = MingguEfektif::tahunAktif();
        $tahun = MingguEfektif::tahunValid($request->query('tahun')) ? $request->query('tahun') : $kini;

        $jenis = $request->query('jenis') === 'kisi' ? 'kisi' : 'perangkat';
        $menunggu = [
            'perangkat' => PerangkatOnline::where('tahun', $tahun)->where('status', 'diajukan')->count(),
            'kisi' => PerangkatKisi::where('status', 'diajukan')->whereHas('perangkat', fn ($q) => $q->where('tahun', $tahun))->count(),
        ];
        $baris = $jenis === 'kisi' ? $this->barisKisi($user, $tahun) : $this->barisPerangkat($user, $tahun, $tahun === $kini);
        $kelompok = $jenis === 'kisi' ? Arr::except(self::KELOMPOK, 'belum') : self::KELOMPOK;
        $pilih = $request->query('status');

        return view('perangkat-online.pengesahan', [
            'jenis' => $jenis,
            'menunggu' => $menunggu,
            'tahun' => $tahun,
            'daftarTahun' => PerangkatOnline::distinct()->pluck('tahun')->push($kini)->unique()->sortDesc()->values(),
            'baris' => $baris->values(),
            'jumlah' => $baris->countBy('status'),
            'judul' => $kelompok,
            'kelompok' => isset($kelompok[$pilih]) ? $pilih : 'diajukan',
            'mengesahkan' => $user->canAccess('sahkan_perangkat'),
        ]);
    }

    /** Satu baris daftar; $o = yang diajukan (perangkatnya sendiri atau satu kisi-kisi). */
    private function baris(User $user, PerangkatOnline $p, PerangkatOnline|PerangkatKisi $o, Collection $diampu, string $ket, string $url): array
    {
        return [
            'guru' => $p->guru?->nama ?? 'Guru terhapus',
            'mapel' => ($p->pelajaran?->nama ?? 'Mapel terhapus').', kelas '.$p->romawi(),
            'kelas' => $diampu["{$p->id_guru}|{$p->id_pelajaran}|{$p->tingkat}"]['kelas'] ?? '',
            'ket' => $ket,
            'status' => $o->status,
            'catatan' => $o->status === 'revisi' ? (string) $o->catatan : '',
            'tanggal' => match ($o->status) {
                'diajukan' => 'Diajukan '.$o->diajukan_pada?->locale('id')->isoFormat('D MMM Y, HH.mm'),
                'disahkan' => 'Disahkan '.$o->disahkan_pada?->locale('id')->isoFormat('D MMM Y'),
                default => '',
            },
            'bisa' => $o->status === 'diajukan' && $p->bolehDisahkan($user),
            'milik' => $p->dimiliki($user),
            'url' => $p->dimiliki($user) || $o->sudahDiajukan() ? $url : null,
        ];
    }

    private function barisPerangkat(User $user, string $tahun, bool $berjalan): Collection
    {
        // Isi perangkat (cp, prosem, arsip) tidak dibutuhkan di daftar.
        $semua = PerangkatOnline::select(['uuid', 'id_guru', 'id_pelajaran', 'tingkat', 'tahun', 'status', 'catatan', 'diajukan_pada', 'disahkan_pada'])
            ->with(self::MUAT)->where('tahun', $tahun)->where('status', '!=', 'draf')->orderBy('diajukan_pada')->get();
        $diampu = $this->diampu();
        $baris = $semua->map(fn ($p) => $this->baris($user, $p, $p, $diampu, '', route('susun.edit', $p)))->toBase();
        if (! $berjalan) {
            return $baris;
        }
        // Hanya nama dan mapelnya: isi draf tidak dibuka untuk siapa pun selain gurunya.
        $sudah = $semua->map(fn ($p) => "{$p->id_guru}|{$p->id_pelajaran}|{$p->tingkat}")->flip();

        return $baris->concat($diampu->reject(fn ($n, $k) => $sudah->has($k))->values());
    }

    private function barisKisi(User $user, string $tahun): Collection
    {
        $diampu = $this->diampu();

        return PerangkatKisi::select(['uuid', 'id_perangkat', 'semester', 'jenis_penilaian', 'status', 'catatan', 'diajukan_pada', 'disahkan_pada'])
            ->with(['perangkat:uuid,id_guru,id_pelajaran,tingkat,tahun', 'perangkat.guru:uuid,id_login,nama', 'perangkat.guru.user:uuid,access', 'perangkat.pelajaran:uuid,nama'])->withCount('soal')
            ->whereHas('perangkat', fn ($q) => $q->where('tahun', $tahun))->where('status', '!=', 'draf')->orderBy('diajukan_pada')->get()
            ->map(fn ($k) => $this->baris(
                $user, $k->perangkat, $k, $diampu, "{$k->jenis_penilaian}, semester ".($k->semester === 1 ? 'ganjil' : 'genap').", {$k->soal_count} soal",
                route('susun.edit', ['perangkat' => $k->id_perangkat, 'bagian' => 'kisi', 'k' => $k->uuid]),
            ))->toBase();
    }

    /** Semua guru + mapel + tingkat dari pembagian mengajar. @return Collection<string, array> */
    private function diampu(): Collection
    {
        return Ngajar::with(['guru:uuid,nama', 'pelajaran:uuid,nama,urutan', 'kelas:uuid,tingkat,kelas'])->get()->filter(fn ($n) => $n->guru && $n->pelajaran && $n->kelas)
            ->sortBy(fn ($n) => sprintf('%s|%05d|%02d%s', $n->guru->nama, $n->pelajaran->urutan ?? 0, $n->kelas->tingkat, $n->kelas->kelas))
            ->groupBy(fn ($n) => $n->id_guru.'|'.$n->id_pelajaran.'|'.$n->kelas->tingkat)
            ->map(fn ($g) => [
                'url' => null, 'ket' => '', 'guru' => $g[0]->guru->nama,
                'mapel' => $g[0]->pelajaran->nama.', kelas '.(PerangkatOnline::ROMAWI[(int) $g[0]->kelas->tingkat] ?? $g[0]->kelas->tingkat),
                'kelas' => $g->map(fn ($x) => $x->kelas->tingkat.$x->kelas->kelas)->join(', '),
                'status' => 'belum', 'catatan' => '', 'tanggal' => '', 'bisa' => false, 'milik' => false,
            ]);
    }

    /** Kunci perangkat dulu, lalu kisi-kisinya; urutannya sama di semua aksi supaya tidak saling menunggu. */
    private function kunci(PerangkatOnline $perangkat, ?PerangkatKisi $kisi): array
    {
        $p = PerangkatOnline::whereKey($perangkat->uuid)->lockForUpdate()->firstOrFail();

        return [$p, $kisi ? PerangkatKisi::whereKey($kisi->uuid)->lockForUpdate()->firstOrFail() : $p];
    }

    private function milik(Request $request, PerangkatOnline $p, ?PerangkatKisi $kisi): void
    {
        abort_unless($p->dimiliki($request->user()), 403, 'Perangkat ajar ini milik guru lain.');
        abort_if($kisi && $kisi->id_perangkat !== $p->uuid, 404);
    }

    /** Alasan belum bisa diajukan atau disahkan; null = siap. */
    private function halangan(PerangkatOnline $p, ?PerangkatKisi $kisi): ?string
    {
        if (! $kisi) {
            $kurang = (new PerangkatHitung($p))->kurang()['tujuan'];

            return $kurang ? "Materi dan tujuan: $kurang." : null;
        }
        $kurang = $kisi->kurang();

        return $p->status !== 'disahkan' ? 'Perangkat ajarnya harus disahkan dulu.' : ($kurang ? "$kurang." : null);
    }

    public function ajukan(Request $request, PerangkatOnline $perangkat, ?PerangkatKisi $kisi = null): RedirectResponse
    {
        $this->milik($request, $perangkat, $kisi);
        $apa = $kisi ? 'Kisi-kisi' : 'Perangkat ajar';
        $gagal = DB::transaction(function () use ($perangkat, $kisi, $apa) {
            [$p, $o] = $this->kunci($perangkat, $kisi);
            if (! $o->bisaDiubah()) {
                return "$apa ini sudah diajukan.";
            }
            if ($sebab = $this->halangan($p, $kisi ? $o : null)) {
                return "Belum bisa diajukan. $sebab";
            }
            $o->forceFill(['status' => 'diajukan', 'diajukan_pada' => now()])->save();

            return null;
        });
        if ($gagal) {
            return back()->with('error', $gagal);
        }
        Notification::send($this->penerima($perangkat), new PerangkatAjarNotification($perangkat->refresh(), 'diajukan', $kisi?->refresh()));

        return back()->with('success', "$apa diajukan. Anda mendapat pemberitahuan setelah diperiksa.");
    }

    /** Pengajuan dibatalkan gurunya sebelum diperiksa. */
    public function tarik(Request $request, PerangkatOnline $perangkat, ?PerangkatKisi $kisi = null): RedirectResponse
    {
        $this->milik($request, $perangkat, $kisi);
        $jadi = DB::transaction(function () use ($perangkat, $kisi) {
            [, $o] = $this->kunci($perangkat, $kisi);

            return $o->status === 'diajukan' && $o->forceFill(['status' => $o->catatan ? 'revisi' : 'draf', 'diajukan_pada' => null])->save();
        });

        return $jadi ? back()->with('success', 'Pengajuan ditarik. Isinya bisa diubah lagi.')
            : back()->with('error', 'Pengajuan ini sudah diperiksa, jadi tidak bisa ditarik.');
    }

    public function sahkan(Request $request, PerangkatOnline $perangkat, ?PerangkatKisi $kisi = null): RedirectResponse
    {
        return $this->putuskan($request, $perangkat, $kisi, ['diajukan'], function (PerangkatOnline $p, PerangkatOnline|PerangkatKisi $o) use ($request) {
            $h = new PerangkatHitung($p);

            return [
                'status' => 'disahkan', 'catatan' => null, 'disahkan_oleh' => $request->user()->uuid, 'disahkan_pada' => now(),
                'arsip' => ($o instanceof PerangkatKisi ? $o->bekukan($p, $h->kode()) : $h->arsip()) + [
                    'kepala' => PerangkatCetak::arsipKepala(),
                    'pengesah' => $request->user()->guru?->nama ?? $request->user()->username,
                ],
            ];
        }, 'disahkan');
    }

    /** Kembalikan ke guru dengan catatan; juga dipakai untuk membuka lagi yang sudah disahkan. */
    public function kembalikan(Request $request, PerangkatOnline $perangkat, ?PerangkatKisi $kisi = null): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:1000']], ['catatan.required' => 'Tulis dulu apa yang perlu diperbaiki.'], ['catatan' => 'catatan']);

        return $this->putuskan($request, $perangkat, $kisi, ['diajukan', 'disahkan'], fn () => [
            'status' => 'revisi', 'catatan' => trim($data['catatan']), 'diajukan_pada' => null, 'disahkan_oleh' => null, 'disahkan_pada' => null, 'arsip' => null,
        ], 'dikembalikan');
    }

    /** @param list<string> $dari status yang boleh diputuskan */
    private function putuskan(Request $request, PerangkatOnline $perangkat, ?PerangkatKisi $kisi, array $dari, callable $isi, string $kabar): RedirectResponse
    {
        abort_unless($perangkat->bolehDisahkan($request->user()), 403, 'Anda tidak bisa mengesahkan perangkat ajar ini.');
        abort_if($kisi && $kisi->id_perangkat !== $perangkat->uuid, 404);
        $apa = $kisi ? 'Kisi-kisi' : 'Perangkat ajar';
        $versi = (string) $request->input('versi');
        $gagal = DB::transaction(function () use ($perangkat, $kisi, $dari, $isi, $versi, $kabar, $apa) {
            [$p, $o] = $this->kunci($perangkat, $kisi);
            // Yang diputuskan harus sama dengan yang dibaca: guru bisa saja menarik lalu mengubahnya.
            if (! in_array($o->status, $dari, true) || $versi !== $o->versiAjuan()) {
                return "$apa ini sudah berubah sejak Anda membukanya. Buka lagi, lalu periksa isinya.";
            }
            // Perangkatnya bisa saja dibuka kembali selagi kisi-kisinya menunggu.
            if ($kisi && $kabar === 'disahkan' && $sebab = $this->halangan($p, $o)) {
                return "Belum bisa disahkan. $sebab";
            }
            $o->forceFill($isi($p, $o))->save();

            return null;
        });
        $tujuan = redirect()->route('pengesahan.index', $kisi ? ['jenis' => 'kisi'] : []);
        if ($gagal) {
            return $tujuan->with('error', $gagal);
        }
        $perangkat->refresh();
        $perangkat->guru?->user?->notify(new PerangkatAjarNotification($perangkat, $kabar, $kisi?->refresh()));

        return $tujuan->with('success', "$apa $kabar. Gurunya sudah diberi tahu.");
    }

    /** Kurikulum; ditambah kepala sekolah bila gurunya sendiri Kurikulum. @return Collection<int, User> */
    private function penerima(PerangkatOnline $p): Collection
    {
        $peran = array_keys(array_filter(User::DEFAULT_ROLE_PERMISSIONS, fn ($i) => in_array('sahkan_perangkat', $i, true)));
        $peran = array_merge($peran, RolePermission::where('permission', 'sahkan_perangkat')->pluck('role')->all(), $p->milikPengesah() ? ['kepala'] : []);

        return User::with('guru')->whereIn('access', array_unique($peran))->get()->reject(fn ($u) => $p->dimiliki($u))->values();
    }
}
