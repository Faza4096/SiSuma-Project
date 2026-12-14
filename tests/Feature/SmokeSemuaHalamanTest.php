<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UsulMusnah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuatData;
use Tests\TestCase;

/**
 * Pemeriksaan menyeluruh: setiap halaman GET dibuka dengan data nyata pada
 * berbagai status, sebagai Administrator dan Super TU.
 */
class SmokeSemuaHalamanTest extends TestCase
{
    use BuatData, RefreshDatabase;

    /** @var array<string, mixed> */
    private array $data = [];

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->admin()->create();
        $super = User::factory()->super()->create();
        $unit = $this->unit('UMPEG');
        $klas = $this->klasifikasi('400.7');
        $klas->update(['retensi_kategori' => 'aktif', 'retensi_tahun' => 2]);

        $diterima = $this->suratMasuk($super, ['status' => 'diterima']);
        $selesai = $this->suratMasuk($super, ['status' => 'selesai']);

        $disposisi = $this->disposisi($selesai, $super, [$unit]);
        $disposisi->tujuan->first()->update([
            'status_tindak_lanjut' => 'diproses',
            'catatan' => 'Sedang dikerjakan',
        ]);

        $arsip = $this->suratMasuk($super, [
            'status' => 'diarsipkan',
            'lokasi_arsip' => 'Rak A-1',
            'diarsipkan_pada' => now()->subYears(3),
            'diarsipkan_oleh' => $super->id,
            'retensi_kategori' => 'aktif',
            'retensi_tahun' => 2,
            'retensi_sampai' => now()->subYear(),
        ]);

        $usul = UsulMusnah::create([
            'nomor' => 'USM/0001/XII/2026',
            'tanggal' => now()->toDateString(),
            'status' => 'draf',
            'dibuat_oleh' => $super->id,
        ]);
        $usul->item()->create([
            'surat_masuk_id' => $arsip->id,
            'no_agenda' => $arsip->no_agenda,
            'no_surat' => $arsip->no_surat,
            'perihal' => $arsip->perihal,
            'retensi_kategori' => 'aktif',
            'retensi_tahun' => 2,
            'retensi_sampai' => $arsip->retensi_sampai?->toDateString(),
        ]);

        $usulTetap = UsulMusnah::create([
            'nomor' => 'USM/0002/XII/2026',
            'tanggal' => now()->toDateString(),
            'status' => 'ditetapkan',
            'berita_acara_nomor' => 'BA/0001/XII/2026',
            'dibuat_oleh' => $super->id,
            'ditetapkan_pada' => now(),
            'ditetapkan_oleh' => $admin->id,
        ]);
        $usulTetap->item()->create([
            'surat_masuk_id' => null,
            'no_agenda' => 'AGD/9999/XI/2026',
            'no_surat' => '400.7/9999-TU',
            'perihal' => 'Arsip contoh berita acara',
            'retensi_kategori' => 'aktif',
            'retensi_tahun' => 2,
            'retensi_sampai' => now()->subYear()->toDateString(),
        ]);

        $terhapus = $this->suratMasuk($super, ['status' => 'diterima']);
        $terhapus->delete();

        $this->data = compact('admin', 'super', 'unit', 'diterima', 'selesai', 'disposisi', 'arsip', 'usul', 'usulTetap', 'terhapus');
    }

    private function bukaSemua(User $user): void
    {
        $id = fn (string $k) => $this->data[$k]->id;
        $rute = [
            'dashboard',
            'surat-masuk.index',
            'surat-masuk.create',
            'surat-masuk.sampah',
            'register.index',
            'register.kalibrasi',
            'arsip.index',
            'laporan.index',
            'laporan.tindak-lanjut',
            'notifikasi.index',
            'pengaturan.cetak.edit',
            'profile.edit',
        ];

        foreach ($rute as $nama) {
            $res = $this->actingAs($user)->get(route($nama));
            $this->assertLessThan(500, $res->status(), "GET {$nama} gagal ({$res->status()}).");
        }

        // Halaman dengan parameter.
        $berparameter = [
            route('surat-masuk.show', $id('diterima')),
            route('surat-masuk.edit', $id('diterima')),
            route('surat-masuk.show', $id('selesai')),
            route('surat-masuk.show', $id('arsip')),
            route('register.form', $id('diterima')),
            route('surat-masuk.hapus-permanen.form', $id('terhapus')),
            route('register.kartu', $id('disposisi')),
            route('retensi.show', $id('usul')),
            route('retensi.show', $id('usulTetap')),
        ];

        foreach ($berparameter as $url) {
            $res = $this->actingAs($user)->get($url);
            $this->assertLessThan(500, $res->status(), "GET {$url} gagal ({$res->status()}).");
        }

        // Filter daftar dan ekspor.
        $kueri = [
            route('surat-masuk.index', ['status' => 'selesai', 'sifat' => 'biasa', 'cari' => 'uji', 'dari' => now()->subMonth()->toDateString(), 'sampai' => now()->toDateString()]),
            route('surat-masuk.index', ['instansi_id' => $this->data['diterima']->instansi_id, 'klasifikasi_id' => $this->data['diterima']->klasifikasi_id]),
            route('register.index', ['unit' => $id('unit'), 'status' => 'diproses', 'cari' => 'uji']),
            route('arsip.index', ['cari' => 'uji']),
            route('laporan.index', ['status' => 'selesai', 'dari' => now()->subMonth()->toDateString(), 'sampai' => now()->toDateString()]),
            route('laporan.tindak-lanjut', ['unit' => $id('unit'), 'status' => 'diproses']),
        ];

        foreach ($kueri as $url) {
            $res = $this->actingAs($user)->get($url);
            $this->assertLessThan(500, $res->status(), "GET {$url} gagal ({$res->status()}).");
        }

        foreach ([route('register.ekspor'), route('arsip.ekspor'), route('laporan.ekspor')] as $url) {
            $res = $this->actingAs($user)->get($url);
            $this->assertSame(200, $res->status(), "GET {$url} gagal ({$res->status()}).");
            $res->assertDownload();
        }

        $res = $this->actingAs($user)->get(route('laporan.pdf'));
        $this->assertLessThan(500, $res->status(), 'GET laporan.pdf gagal ('.$res->status().').');

        $res = $this->actingAs($user)->get(route('arsip.pdf'));
        $this->assertLessThan(500, $res->status(), 'GET arsip.pdf gagal ('.$res->status().').');

        $res = $this->actingAs($user)->get(route('retensi.berita-acara', $id('usulTetap')));
        $this->assertLessThan(500, $res->status(), 'GET berita-acara gagal ('.$res->status().').');
    }

    public function test_semua_halaman_super_tu(): void
    {
        $this->bukaSemua($this->data['super']);
    }

    public function test_semua_halaman_administrator(): void
    {
        $admin = $this->data['admin'];

        $this->bukaSemua($admin);

        // Halaman khusus administrator.
        foreach ([
            'unit-kerja.index',
            'unit-kerja.create',
            'klasifikasi.index',
            'klasifikasi.create',
            'instansi.index',
            'instansi.create',
            'pengguna.index',
            'pengguna.create',
            'log.index',
            'pengaturan.edit',
        ] as $nama) {
            $res = $this->actingAs($admin)->get(route($nama));
            $this->assertLessThan(500, $res->status(), "GET {$nama} gagal ({$res->status()}).");
        }

        foreach ([
            route('unit-kerja.edit', $this->data['unit']->kode === 'UMPEG' ? $this->data['unit']->id : $this->data['unit']->id),
            route('klasifikasi.edit', $this->data['diterima']->klasifikasi_id),
            route('instansi.edit', $this->data['diterima']->instansi_id),
            route('pengguna.edit', $this->data['super']->id),
            route('retensi.berita-acara.pdf', $this->data['usulTetap']->id),
        ] as $url) {
            $res = $this->actingAs($admin)->get($url);
            $this->assertLessThan(500, $res->status(), "GET {$url} gagal ({$res->status()}).");
        }
    }

    public function test_semua_halaman_kosong_tanpa_data(): void
    {
        // Basis data kosong: halaman tidak boleh error walau tanpa surat/arsip.
        DB::table('usul_musnah_item')->delete();
        DB::table('usul_musnah')->delete();
        DB::table('disposisi_tujuan')->delete();
        DB::table('disposisi')->delete();
        DB::table('surat_masuk')->delete();

        $super = $this->data['super'];

        foreach ([
            'dashboard', 'surat-masuk.index', 'surat-masuk.create', 'surat-masuk.sampah',
            'register.index', 'register.kalibrasi', 'arsip.index', 'laporan.index',
            'laporan.tindak-lanjut', 'notifikasi.index', 'retensi.index', 'profile.edit',
        ] as $nama) {
            $res = $this->actingAs($super)->get(route($nama));
            $this->assertLessThan(500, $res->status(), "GET {$nama} tanpa data gagal ({$res->status()}).");
        }

        foreach (['register.ekspor', 'arsip.ekspor', 'laporan.ekspor'] as $nama) {
            $res = $this->actingAs($super)->get(route($nama));
            $this->assertLessThan(500, $res->status(), "GET {$nama} tanpa data gagal ({$res->status()}).");
            $res->assertDownload();
        }
    }
}
