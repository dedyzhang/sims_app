<?php

namespace Tests\Feature;

use App\Models\User;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\LaporanKerusakan;
use App\Sarpras\Models\Peminjaman;
use App\Sarpras\Models\Perbaikan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SarprasPerbaikanTest extends TestCase
{
    use RefreshDatabase;

    public function test_batal_order_mandiri_terakhir_melepas_status_tanpa_mengubah_kondisi(): void
    {
        $admin = User::create(['username' => 'uji_batal', 'access' => 'superadmin', 'password' => 'dummy-test-only']);
        $aset = Aset::create(['kode' => 'AST-BATAL', 'nama' => 'AC', 'kondisi' => 'rusak_ringan', 'status' => 'aktif']);
        $this->actingAs($admin);
        foreach (['antri', 'dikerjakan'] as $status) {
            $this->post(route('sarpras.perbaikan.store'), [
                'aset_id' => $aset->id, 'deskripsi' => 'Servis AC', 'status' => $status, 'biaya' => 0,
            ])->assertSessionHas('sukses');
        }
        $this->assertSame('perbaikan', $aset->fresh()->status);
        foreach ($aset->perbaikan()->orderBy('status')->get() as $i => $order) {
            $this->put(route('sarpras.perbaikan.update', $order), [
                'deskripsi' => $order->deskripsi, 'status' => 'batal', 'biaya' => 0,
            ])->assertSessionHas('sukses');
            $this->assertSame($i === 0 ? 'perbaikan' : 'aktif', $aset->fresh()->status);
            $this->assertSame('rusak_ringan', $aset->fresh()->kondisi);
        }
    }

    public function test_tolak_laporan_terakhir_setelah_pengembalian_melepas_status_tanpa_mengubah_kondisi(): void
    {
        $admin = User::create(['username' => 'uji_tolak', 'access' => 'superadmin', 'password' => 'dummy-test-only']);
        $aset = Aset::create(['kode' => 'AST-TOLAK', 'nama' => 'AC', 'kondisi' => 'rusak_ringan', 'status' => 'dipinjam']);
        $pinjaman = Peminjaman::create([
            'kode' => 'PJM-TOLAK', 'peminjam_id' => $admin->uuid, 'keperluan' => 'Uji',
            'tgl_pinjam' => today(), 'tgl_kembali_rencana' => today(), 'status' => 'dipinjam',
        ]);
        $pinjaman->items()->create(['aset_id' => $aset->id, 'qty' => 1]);
        foreach (['A', 'B'] as $kode) {
            $aset->laporanKerusakan()->create([
                'kode' => 'LK-TOLAK-'.$kode, 'pelapor_id' => $admin->uuid,
                'deskripsi' => 'Uji', 'urgensi' => 'sedang', 'status' => 'dilaporkan',
            ]);
        }
        $this->actingAs($admin)->post(route('sarpras.peminjaman.kembalikan', $pinjaman))->assertSessionHas('sukses');
        $this->assertSame('perbaikan', $aset->fresh()->status);
        foreach ($aset->laporanKerusakan()->orderBy('kode')->get() as $i => $laporan) {
            $url = route('sarpras.kerusakan.tolak', $laporan);
            $this->post($url, ['alasan_tolak' => 'Tidak terbukti'])->assertSessionHas('sukses');
            $this->assertSame('ditolak', $laporan->fresh()->status);
            $this->assertSame($i === 0 ? 'perbaikan' : 'aktif', $aset->fresh()->status);
            $this->assertSame('rusak_ringan', $aset->fresh()->kondisi);
        }
        $this->post($url, ['alasan_tolak' => 'Ulang'])->assertSessionHas('gagal');
        $this->assertSame('Tidak terbukti', $laporan->fresh()->alasan_tolak);
    }

    public function test_tandai_perbaikan_selesai(): void
    {
        $admin = User::create(['username' => 'sap_prb', 'password' => Hash::make('x'), 'access' => 'superadmin']);

        $prb = Perbaikan::create([
            'kode' => 'PRB-TEST-01', 'deskripsi' => 'Servis AC', 'status' => 'dikerjakan', 'biaya' => 500000,
        ]);

        $this->actingAs($admin)->post('/sarpras/perbaikan/' . $prb->id . '/selesai')->assertRedirect();

        $prb->refresh();
        $this->assertSame('selesai', $prb->status);
        $this->assertNotNull($prb->tgl_selesai);
    }

    public function test_kedua_aksi_selesai_menyisakan_pekerjaan_terbuka_dan_menutup_laporan_setelah_order_terakhir(): void
    {
        $admin = User::create(['username' => 'uji_prb_admin', 'access' => 'superadmin', 'password' => 'dummy-test-only']);
        $aset = Aset::create(['kode' => 'AST-PRB', 'nama' => 'Aset uji', 'kondisi' => 'rusak_berat', 'status' => 'perbaikan']);
        $laporan = LaporanKerusakan::create([
            'kode' => 'LK-PRB', 'aset_id' => $aset->id, 'pelapor_id' => $admin->uuid,
            'deskripsi' => 'Perlu dua order', 'urgensi' => 'tinggi', 'status' => 'diterima',
        ]);
        foreach (['A', 'B'] as $suffix) {
            $laporan->perbaikan()->create([
                'kode' => 'PRB-'.$suffix, 'aset_id' => $aset->id, 'deskripsi' => 'Perbaikan uji',
                'status' => 'dikerjakan', 'biaya' => 0,
            ]);
        }
        [$pertama, $terakhir] = $laporan->perbaikan()->orderBy('kode')->get();

        $this->actingAs($admin)->post(route('sarpras.perbaikan.selesai', $pertama))->assertSessionHas('sukses');
        $this->assertSame('diterima', $laporan->fresh()->status);
        $this->assertSame('perbaikan', $aset->fresh()->status);
        $this->assertSame('rusak_berat', $aset->fresh()->kondisi);

        $this->put(route('sarpras.perbaikan.update', $terakhir), [
            'deskripsi' => $terakhir->deskripsi, 'status' => 'selesai', 'biaya' => 0,
        ])->assertRedirect(route('sarpras.perbaikan.show', $terakhir))->assertSessionHasNoErrors();
        $this->assertSame($laporan->id, $terakhir->fresh()->laporan_id);
        $this->assertSame(today()->toDateString(), $terakhir->fresh()->tgl_selesai?->toDateString());
        $this->assertSame('selesai', $laporan->fresh()->status);
        $this->assertSame('aktif', $aset->fresh()->status);
        $this->assertSame('baik', $aset->fresh()->kondisi);

        $this->travel(1)->days();
        $this->post(route('sarpras.perbaikan.selesai', $pertama))->assertRedirect();
        $this->assertSame(today()->subDay()->toDateString(), $pertama->fresh()->tgl_selesai?->toDateString());
        $this->travelBack();
    }

    public function test_selesai_tidak_mengaktifkan_aset_dengan_laporan_lain_atau_pinjaman_aktif(): void
    {
        $admin = User::create(['username' => 'uji_prb_admin', 'access' => 'superadmin', 'password' => 'dummy-test-only']);
        $aset = Aset::create(['kode' => 'AST-PINJAM', 'nama' => 'Aset uji', 'kondisi' => 'rusak_ringan', 'status' => 'perbaikan']);
        $laporan = LaporanKerusakan::create([
            'kode' => 'LK-LAIN', 'aset_id' => $aset->id, 'pelapor_id' => $admin->uuid,
            'deskripsi' => 'Kerusakan lain', 'urgensi' => 'sedang', 'status' => 'dilaporkan',
        ]);
        $pinjaman = Peminjaman::create([
            'kode' => 'PJM-PRB', 'peminjam_id' => $admin->uuid, 'keperluan' => 'Uji',
            'tgl_pinjam' => today(), 'tgl_kembali_rencana' => today(), 'status' => 'terlambat',
        ]);
        $pinjaman->items()->create(['aset_id' => $aset->id, 'qty' => 1]);

        $this->actingAs($admin);
        foreach (['rusak_ringan', 'baik'] as $kondisi) {
            $perbaikan = Perbaikan::create([
                'kode' => 'PRB-PINJAM-'.$kondisi, 'aset_id' => $aset->id,
                'deskripsi' => 'Perbaikan uji', 'status' => 'antri', 'biaya' => 0,
            ]);
            $this->post(route('sarpras.perbaikan.selesai', $perbaikan))->assertSessionHas('sukses');
            $this->assertSame('dipinjam', $aset->fresh()->status);
            $this->assertSame($kondisi, $aset->fresh()->kondisi);
            $laporan->update(['status' => 'ditolak']);
        }
    }

    public function test_kegagalan_menyimpan_aset_membatalkan_penyelesaian_order_dan_laporan(): void
    {
        $admin = User::create(['username' => 'uji_prb_admin', 'access' => 'superadmin', 'password' => 'dummy-test-only']);
        $aset = Aset::create(['kode' => 'AST-ROLLBACK', 'nama' => 'Aset uji', 'kondisi' => 'rusak_ringan', 'status' => 'perbaikan']);
        $laporan = LaporanKerusakan::create([
            'kode' => 'LK-ROLLBACK', 'aset_id' => $aset->id, 'pelapor_id' => $admin->uuid,
            'deskripsi' => 'Uji transaksi', 'urgensi' => 'sedang', 'status' => 'diterima',
        ]);
        $order = $laporan->perbaikan()->create([
            'kode' => 'PRB-ROLLBACK', 'aset_id' => $aset->id, 'deskripsi' => 'Uji transaksi', 'status' => 'dikerjakan', 'biaya' => 0,
        ]);
        Event::listen('eloquent.updating: '.Aset::class, function (Aset $model) use ($aset) {
            if ($model->is($aset)) {
                throw new RuntimeException('Simulasi gagal menyimpan aset');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->post(route('sarpras.perbaikan.selesai', $order));
            $this->fail('Perubahan aset seharusnya gagal.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulasi gagal menyimpan aset', $exception->getMessage());
        }
        $this->assertSame('dikerjakan', $order->fresh()->status);
        $this->assertNull($order->fresh()->tgl_selesai);
        $this->assertSame('diterima', $laporan->fresh()->status);
        $this->assertSame('perbaikan', $aset->fresh()->status);
    }

    public function test_order_baru_yang_langsung_selesai_memakai_alur_penyelesaian_yang_sama(): void
    {
        $admin = User::create(['username' => 'uji_prb_admin', 'access' => 'superadmin', 'password' => 'dummy-test-only']);
        $aset = Aset::create(['kode' => 'AST-LANGSUNG', 'nama' => 'Aset uji', 'kondisi' => 'rusak_ringan', 'status' => 'perbaikan']);
        $laporan = LaporanKerusakan::create([
            'kode' => 'LK-LANGSUNG', 'aset_id' => $aset->id, 'pelapor_id' => $admin->uuid,
            'deskripsi' => 'Kerusakan uji', 'urgensi' => 'sedang', 'status' => 'diterima',
        ]);

        $this->actingAs($admin)->post(route('sarpras.perbaikan.store'), [
            'laporan_id' => $laporan->id, 'deskripsi' => 'Sudah diperbaiki', 'status' => 'selesai', 'biaya' => 0,
        ])->assertSessionHas('sukses');

        $order = $laporan->perbaikan()->sole();
        $this->assertSame($aset->id, $order->aset_id);
        $this->assertSame(today()->toDateString(), $order->tgl_selesai?->toDateString());
        $this->assertSame('selesai', $laporan->fresh()->status);
        $this->assertSame('aktif', $aset->fresh()->status);
    }

    public function test_detail_order_aktif_terlihat_dan_tautan_laporan_tunduk_pada_akses_pelapor(): void
    {
        $guru = User::create(['username' => 'uji_prb_guru', 'access' => 'guru', 'password' => 'dummy-test-only']);
        $guruLain = User::create(['username' => 'uji_prb_lain', 'access' => 'guru', 'password' => 'dummy-test-only']);
        $laporan = LaporanKerusakan::create([
            'kode' => 'LK-TAUTAN', 'pelapor_id' => $guru->uuid,
            'deskripsi' => 'Kerusakan uji', 'urgensi' => 'sedang', 'status' => 'diterima',
        ]);
        $order = $laporan->perbaikan()->create(['kode' => 'PRB-TAUTAN', 'deskripsi' => 'Servis', 'status' => 'antri', 'biaya' => 0]);
        $detail = route('sarpras.perbaikan.show', $order);
        $detailLaporan = route('sarpras.kerusakan.show', $laporan);

        $this->actingAs($guru)->get(route('sarpras.perbaikan.index'))->assertSee('href="'.$detail.'"', false);
        $this->get($detail)->assertOk()->assertSee('href="'.$detailLaporan.'"', false);
        $this->actingAs($guruLain)->get($detail)->assertOk()->assertDontSee('href="'.$detailLaporan.'"', false);
    }
}
