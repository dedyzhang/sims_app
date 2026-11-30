<?php

namespace Tests\Unit;

use App\Support\KoneksiPersisten;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\SQLiteConnection;
use Mockery;
use PDO;
use Tests\TestCase;

/**
 * DB_PERSISTENT=true (Hostinger: maks 20 koneksi MySQL BARU per detik per akun). Koneksi
 * dipakai ulang antar-request, jadi sisa transaksi request lain yg mati di tengah wajib
 * dibersihkan (ROLLBACK) saat sambungan pertama kali dipakai — tanpa membuka koneksi
 * lebih awal dari seharusnya.
 */
class KoneksiPersistenTest extends TestCase
{
    private function koneksiMysql(PDO $pdo, bool $persisten, int &$dibuka): MySqlConnection
    {
        $opsi = $persisten ? [PDO::ATTR_PERSISTENT => true] : [];

        return new MySqlConnection(function () use ($pdo, &$dibuka) {
            $dibuka++;

            return $pdo;
        }, 'db', '', ['driver' => 'mysql', 'name' => 'mysql', 'options' => $opsi]);
    }

    public function test_koneksi_persisten_dibersihkan_sekali_saat_pertama_dipakai_dan_tetap_lazy(): void
    {
        $pdo = Mockery::mock(PDO::class);
        $pdo->shouldReceive('exec')->once()->with('ROLLBACK')->andReturn(0);
        $dibuka = 0;
        $koneksi = $this->koneksiMysql($pdo, true, $dibuka);

        // Lewat event sungguhan → membuktikan listener terdaftar di AppServiceProvider.
        event(new ConnectionEstablished($koneksi));
        $this->assertSame(0, $dibuka, 'tak boleh membuka koneksi sebelum benar2 dipakai');

        $this->assertSame($pdo, $koneksi->getPdo());
        $this->assertSame($pdo, $koneksi->getPdo());
        $this->assertSame(1, $dibuka);
    }

    public function test_reconnect_ikut_dibersihkan_lagi(): void
    {
        $pdo = Mockery::mock(PDO::class);
        $pdo->shouldReceive('exec')->twice()->with('ROLLBACK')->andReturn(0);
        $dibuka = 0;
        $koneksi = $this->koneksiMysql($pdo, true, $dibuka);

        event(new ConnectionEstablished($koneksi));
        $koneksi->getPdo();

        // Simulasi reconnect: Laravel memasang closure baru lalu memancarkan event lagi.
        $koneksi->setPdo(function () use ($pdo, &$dibuka) {
            $dibuka++;

            return $pdo;
        });
        event(new ConnectionEstablished($koneksi));
        $koneksi->getPdo();

        $this->assertSame(2, $dibuka);
    }

    public function test_tanpa_persisten_tidak_menyentuh_koneksi(): void
    {
        $pdo = Mockery::mock(PDO::class);
        $pdo->shouldNotReceive('exec');
        $dibuka = 0;
        $koneksi = $this->koneksiMysql($pdo, false, $dibuka);

        $mentahSebelum = $koneksi->getRawPdo();
        event(new ConnectionEstablished($koneksi));

        $this->assertSame($mentahSebelum, $koneksi->getRawPdo());
        $this->assertFalse(KoneksiPersisten::aktif($koneksi));
    }

    public function test_sqlite_tidak_pernah_dianggap_persisten(): void
    {
        $koneksi = new SQLiteConnection(fn () => Mockery::mock(PDO::class), ':memory:', '', [
            'driver' => 'sqlite', 'options' => [PDO::ATTR_PERSISTENT => true],
        ]);

        $this->assertFalse(KoneksiPersisten::aktif($koneksi));
    }

    public function test_gagal_ROLLBACK_tidak_menggagalkan_request(): void
    {
        $pdo = Mockery::mock(PDO::class);
        $pdo->shouldReceive('exec')->once()->with('ROLLBACK')->andThrow(new \PDOException('MySQL server has gone away'));
        $dibuka = 0;
        $koneksi = $this->koneksiMysql($pdo, true, $dibuka);

        KoneksiPersisten::pasangPembersih($koneksi);

        $this->assertSame($pdo, $koneksi->getPdo());
    }

    /** Baca ulang config/database.php dgn nilai DB_PERSISTENT tertentu. */
    private function opsiMysqlDengan(?string $nilai): array
    {
        $kunci = 'DB_PERSISTENT';
        $lama = [$_ENV[$kunci] ?? null, $_SERVER[$kunci] ?? null, getenv($kunci)];

        try {
            if ($nilai === null) {
                unset($_ENV[$kunci], $_SERVER[$kunci]);
                putenv($kunci);
            } else {
                $_ENV[$kunci] = $_SERVER[$kunci] = $nilai;
                putenv("{$kunci}={$nilai}");
            }

            return (require config_path('database.php'))['connections'];
        } finally {
            [$env, $server, $getenv] = $lama;
            if ($env === null) { unset($_ENV[$kunci]); } else { $_ENV[$kunci] = $env; }
            if ($server === null) { unset($_SERVER[$kunci]); } else { $_SERVER[$kunci] = $server; }
            $getenv === false ? putenv($kunci) : putenv("{$kunci}={$getenv}");
        }
    }

    public function test_saklar_env_db_persistent(): void
    {
        if (! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('pdo_mysql tak terpasang.');
        }

        $nyala = $this->opsiMysqlDengan('true');
        $this->assertTrue($nyala['mysql']['options'][PDO::ATTR_PERSISTENT] ?? false);
        $this->assertTrue($nyala['mariadb']['options'][PDO::ATTR_PERSISTENT] ?? false);

        $this->assertArrayNotHasKey(PDO::ATTR_PERSISTENT, $this->opsiMysqlDengan('false')['mysql']['options']);
        $this->assertArrayNotHasKey(PDO::ATTR_PERSISTENT, $this->opsiMysqlDengan(null)['mysql']['options'], 'default = mati');
    }
}
