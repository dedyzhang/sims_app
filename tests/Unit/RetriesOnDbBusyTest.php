<?php

namespace Tests\Unit;

use App\Http\Controllers\Concerns\RetriesOnDbBusy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Sleep;
use PDOException;
use Tests\TestCase;

/**
 * Satu-satunya "coba lagi" server utk endpoint ujian: maks 1x ulang dgn jeda acak 0,3–0,8 dtk
 * (Hostinger membatasi 20 koneksi MySQL BARU per detik — ulang rapat di detik yg sama justru
 * berebut jatah), lalu gagal cepat ke handler 503 + Retry-After & browser yg menunggu.
 */
class RetriesOnDbBusyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake(); // jeda retry() tak benar-benar ditunggu di test
    }

    private function host(): object
    {
        return new class {
            use RetriesOnDbBusy;

            public function coba(callable $fn)
            {
                return $this->retryOnDbBusy($fn);
            }
        };
    }

    private function dbBusyException(): QueryException
    {
        return new QueryException(
            'mysql', 'select 1', [],
            new PDOException('SQLSTATE[HY000] [2002] Operation not permitted')
        );
    }

    public function test_berhasil_di_percobaan_kedua_setelah_gagal_sekali_dgn_jeda_acak(): void
    {
        $percobaan = 0;

        $hasil = $this->host()->coba(function () use (&$percobaan) {
            $percobaan++;
            if ($percobaan < 2) {
                throw $this->dbBusyException();
            }

            return 'sukses';
        });

        $this->assertSame('sukses', $hasil);
        $this->assertSame(2, $percobaan);
        Sleep::assertSleptTimes(1);
        Sleep::assertSlept(fn ($durasi) => $durasi->totalMilliseconds >= 300 && $durasi->totalMilliseconds <= 800);
    }

    public function test_menyerah_setelah_dua_percobaan(): void
    {
        $percobaan = 0;

        $this->expectException(QueryException::class);

        try {
            $this->host()->coba(function () use (&$percobaan) {
                $percobaan++;
                throw $this->dbBusyException();
            });
        } finally {
            $this->assertSame(2, $percobaan, 'maks 1x ulang — gagal cepat, browser yg menunggu');
        }
    }

    public function test_exception_lain_langsung_dilempar_tanpa_diulang(): void
    {
        $percobaan = 0;

        $this->expectException(\RuntimeException::class);

        try {
            $this->host()->coba(function () use (&$percobaan) {
                $percobaan++;
                throw new \RuntimeException('Bug sungguhan, bukan server sibuk.');
            });
        } finally {
            $this->assertSame(1, $percobaan, 'exception non-DbBusy tak boleh ikut diulang');
        }
    }
}
