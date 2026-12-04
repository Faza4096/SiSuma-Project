<?php

namespace Tests\Feature;

use App\Models\Klasifikasi;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Models\UsulMusnah;
use App\Models\UsulMusnahItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PDOException;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class RetensiArsipTest extends TestCase
{
    use BuatData, RefreshDatabase;

    public function test_klasifikasi_menyimpan_kategori_dan_jumlah_tahun_retensi(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('klasifikasi.store'), [
            'kode' => '400.7',
            'uraian' => 'Kesehatan',
            'retensi_kategori' => 'aktif',
            'retensi_tahun' => 5,
        ])->assertRedirect(route('klasifikasi.index'));

        $klasifikasi = Klasifikasi::where('kode', '400.7')->firstOrFail();
        $this->assertSame('aktif', $klasifikasi->retensi_kategori);
        $this->assertSame(5, $klasifikasi->retensi_tahun);

        // Permanen tidak menyimpan jumlah tahun.
        $this->actingAs($admin)->put(route('klasifikasi.update', $klasifikasi), [
            'kode' => '400.7',
            'uraian' => 'Kesehatan',
            'retensi_kategori' => 'permanen',
            'retensi_tahun' => 5,
        ])->assertRedirect(route('klasifikasi.index'));

        $klasifikasi->refresh();
        $this->assertSame('permanen', $klasifikasi->retensi_kategori);
        $this->assertNull($klasifikasi->retensi_tahun);
    }

    public function test_jumlah_tahun_wajib_untuk_kategori_aktif(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('klasifikasi.store'), [
            'kode' => '400.7',
            'uraian' => 'Kesehatan',
            'retensi_kategori' => 'aktif',
        ])->assertSessionHasErrors('retensi_tahun');
    }

    public function test_arsipkan_menyalin_kebijakan_retensi_klasifikasi(): void
    {
        $super = User::factory()->super()->create();
        $klasifikasi = $this->klasifikasi();
        $klasifikasi->update(['retensi_kategori' => 'inaktif', 'retensi_tahun' => 10]);

        $surat = $this->suratMasuk($super, ['status' => 'selesai', 'klasifikasi_id' => $klasifikasi->id]);

        $this->actingAs($super)
            ->patch(route('surat-masuk.arsipkan', $surat), ['lokasi_arsip' => 'Lemari C-2'])
            ->assertSessionHasNoErrors();

        $surat->refresh();

        $this->assertSame('inaktif', $surat->retensi_kategori);
        $this->assertSame(10, $surat->retensi_tahun);
        $this->assertSame(
            $surat->diarsipkan_pada->copy()->addYears(10)->toDateString(),
            $surat->retensi_sampai->toDateString(),
        );
    }

    public function test_arsip_permanen_tidak_punya_tanggal_akhir_retensi(): void
    {
        $super = User::factory()->super()->create();
        $klasifikasi = $this->klasifikasi();
        $klasifikasi->update(['retensi_kategori' => 'permanen', 'retensi_tahun' => null]);

        $surat = $this->suratMasuk($super, ['status' => 'selesai', 'klasifikasi_id' => $klasifikasi->id]);

        $this->actingAs($super)
            ->patch(route('surat-masuk.arsipkan', $surat), ['lokasi_arsip' => 'Lemari Permanen'])
            ->assertSessionHasNoErrors();

        $surat->refresh();

        $this->assertSame('permanen', $surat->retensi_kategori);
        $this->assertNull($surat->retensi_sampai);
        $this->assertFalse($surat->siapMusnah());
    }

    public function test_hanya_arsip_lewat_retensi_yang_ditandai_siap_musnah(): void
    {
        $super = User::factory()->super()->create();

        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));
        $belum = $this->arsip($super, 'aktif', 5, now()->subYears(1));
        $permanen = $this->arsip($super, 'permanen', null, now()->subYears(10));

        $this->assertTrue($siap->siapMusnah());
        $this->assertFalse($belum->siapMusnah());
        $this->assertFalse($permanen->siapMusnah());

        $respon = $this->actingAs($super)->get(route('retensi.index'))->assertOk();
        $ids = $respon->viewData('siap')->pluck('id')->all();

        $this->assertContains($siap->id, $ids);
        $this->assertNotContains($belum->id, $ids);
        $this->assertNotContains($permanen->id, $ids);
    }

    public function test_usul_musnah_dibuat_dari_arsip_siap_musnah(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
            'keterangan' => 'Sesuai JRA Kabupaten Bogor',
        ])->assertRedirect();

        $usul = UsulMusnah::firstOrFail();

        $this->assertSame('draf', $usul->status);
        $this->assertStringStartsWith('USM/', $usul->nomor);
        $this->assertSame($super->id, $usul->dibuat_oleh);
        $this->assertSame(1, $usul->item()->count());

        $this->assertDatabaseHas('usul_musnah_item', [
            'usul_musnah_id' => $usul->id,
            'surat_masuk_id' => $siap->id,
            'no_agenda' => $siap->no_agenda,
            'no_surat' => $siap->no_surat,
            'retensi_kategori' => 'aktif',
            'retensi_tahun' => 5,
        ]);
    }

    public function test_usul_menolak_arsip_yang_belum_siap_musnah(): void
    {
        $super = User::factory()->super()->create();
        $belum = $this->arsip($super, 'aktif', 5, now()->subYear());

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$belum->id],
            'tanggal' => now()->toDateString(),
        ])->assertSessionHas('err');

        $this->assertSame(0, UsulMusnah::count());
    }

    public function test_arsip_yang_sudah_diusulkan_tidak_dapat_diusulkan_lagi(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $payload = ['ids' => [$siap->id], 'tanggal' => now()->toDateString()];

        $this->actingAs($super)->post(route('retensi.store'), $payload)->assertSessionHasNoErrors();

        $this->actingAs($super)->post(route('retensi.store'), $payload)->assertSessionHas('err');

        $this->assertSame(1, UsulMusnah::count());
    }

    public function test_tetapkan_menerbitkan_berita_acara_yang_dapat_dicetak(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'inaktif', 3, now()->subYears(4));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();

        $this->actingAs($super)
            ->patch(route('retensi.tetapkan', $usul))
            ->assertRedirect(route('retensi.show', $usul));

        $usul->refresh();

        $this->assertSame('ditetapkan', $usul->status);
        $this->assertStringStartsWith('BA/', $usul->berita_acara_nomor);
        $this->assertNotNull($usul->ditetapkan_pada);
        $this->assertSame($super->id, $usul->ditetapkan_oleh);

        $this->actingAs($super)
            ->get(route('retensi.berita-acara', $usul))
            ->assertOk()
            ->assertSee('BERITA ACARA RENCANA PEMUSNAHAN ARSIP')
            ->assertSee('Pemusnahan arsip belum dilaksanakan')
            ->assertSee('Arsip yang akan dimusnahkan')
            ->assertSee($usul->berita_acara_nomor)
            ->assertSee($siap->no_agenda)
            ->assertSee($siap->perihal)
            ->assertSee('1 berkas')
            ->assertDontSee('telah dilaksanakan pemusnahan')
            ->assertDontSee('dilaksanakan pada tanggal');

        $this->actingAs($super)
            ->get(route('retensi.berita-acara.pdf', $usul))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_berita_acara_belum_terbit_untuk_usul_draf(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();

        $this->actingAs($super)->get(route('retensi.berita-acara', $usul))->assertNotFound();
    }

    public function test_usul_draf_dapat_dihapus_tetapi_yang_ditetapkan_tidak(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();

        $this->actingAs($super)->delete(route('retensi.destroy', $usul))
            ->assertRedirect(route('retensi.index'));

        $this->assertSame(0, UsulMusnah::count());
        $this->assertDatabaseMissing('usul_musnah_item', ['surat_masuk_id' => $siap->id]);

        // Usul baru lalu ditetapkan: tidak boleh dihapus.
        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();
        $this->actingAs($super)->patch(route('retensi.tetapkan', $usul));
        $this->actingAs($super)->delete(route('retensi.destroy', $usul))->assertSessionHas('err');

        $this->assertSame(1, UsulMusnah::count());
    }

    public function test_super_dapat_membuka_halaman_usul_musnah(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();

        $this->actingAs($super)
            ->get(route('retensi.show', $usul))
            ->assertOk()
            ->assertSee($usul->nomor)
            ->assertSee($siap->no_agenda);
    }

    public function test_berita_acara_tetap_memuat_arsip_setelah_surat_dihapus_permanen(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();
        $this->actingAs($super)->patch(route('retensi.tetapkan', $usul));

        $noAgenda = $siap->no_agenda;
        $perihal = $siap->perihal;

        $this->actingAs($super)
            ->delete(route('surat-masuk.hapus-permanen', $siap), ['konfirmasi' => $noAgenda])
            ->assertRedirect(route('surat-masuk.index'));

        $this->assertNull(SuratMasuk::withTrashed()->find($siap->id));

        $item = UsulMusnahItem::firstOrFail();
        $this->assertNull($item->surat_masuk_id);
        $this->assertSame($noAgenda, $item->no_agenda);
        $this->assertSame($perihal, $item->perihal);

        $this->actingAs($super)
            ->get(route('retensi.berita-acara', $usul))
            ->assertOk()
            ->assertSee($noAgenda)
            ->assertSee($perihal)
            ->assertSee('1 berkas');
    }

    public function test_arsip_yang_sudah_diusulkan_tidak_muncul_di_daftar_siap_musnah(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $sebelum = $this->actingAs($super)->get(route('retensi.index'))->assertOk();
        $this->assertContains($siap->id, $sebelum->viewData('siap')->pluck('id')->all());

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $sesudah = $this->actingAs($super)->get(route('retensi.index'))->assertOk();
        $this->assertNotContains($siap->id, $sesudah->viewData('siap')->pluck('id')->all());
        $this->assertSame(0, $sesudah->viewData('siap')->total());
    }

    public function test_halaman_klasifikasi_dan_arsip_menampilkan_status_retensi(): void
    {
        $admin = User::factory()->admin()->create();
        $super = User::factory()->super()->create();
        $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($admin)
            ->get(route('klasifikasi.index'))
            ->assertOk()
            ->assertSee('Retensi')
            ->assertSee('5 tahun');

        $this->actingAs($super)
            ->get(route('arsip.index'))
            ->assertOk()
            ->assertSee('Siap musnah');
    }

    public function test_berita_acara_berubah_setelah_pelaksanaan_pemusnahan_dicatat(): void
    {
        $super = User::factory()->super()->create();
        $petugas = User::factory()->admin()->create(['name' => 'Petugas Pelaksana']);
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();
        $this->actingAs($super)->patch(route('retensi.tetapkan', $usul));

        // Sebelum ditandai: dokumen hanya rencana, tanpa klaim pelaksanaan.
        $this->actingAs($super)
            ->get(route('retensi.berita-acara', $usul))
            ->assertOk()
            ->assertSee('BERITA ACARA RENCANA PEMUSNAHAN ARSIP')
            ->assertSee('Pemusnahan arsip belum dilaksanakan')
            ->assertSee('Arsip yang akan dimusnahkan')
            ->assertSee('Jumlah arsip yang akan dimusnahkan')
            ->assertSee('bukan dokumen bernomor baru')
            ->assertDontSee('dilaksanakan pada tanggal')
            ->assertDontSee($petugas->name);

        $tanggal = now()->subDays(2)->startOfDay();

        $this->actingAs($super)->patch(route('retensi.musnahkan', $usul), [
            'tanggal' => $tanggal->toDateString(),
            'petugas_id' => $petugas->id,
        ])->assertSessionHasNoErrors();

        // Setelah ditandai: tanggal dan petugas pelaksana ikut tercetak.
        $this->actingAs($super)
            ->get(route('retensi.berita-acara', $usul))
            ->assertOk()
            ->assertSee('BERITA ACARA PEMUSNAHAN ARSIP')
            ->assertSee('dilaksanakan pada tanggal')
            ->assertSee($tanggal->translatedFormat('d F Y'))
            ->assertSee($petugas->name)
            ->assertSee('Arsip yang telah dimusnahkan')
            ->assertSee('Jumlah arsip yang telah dimusnahkan')
            ->assertSee('bukan dokumen bernomor baru')
            ->assertDontSee('belum dilaksanakan')
            ->assertDontSee('BERITA ACARA RENCANA');
    }

    public function test_detail_surat_yang_dimusnahkan_menautkan_berita_acara(): void
    {
        $super = User::factory()->super()->create();
        $petugas = User::factory()->admin()->create(['name' => 'Petugas Pemusnah']);
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();
        $this->actingAs($super)->patch(route('retensi.tetapkan', $usul));

        // Selama arsip belum dimusnahkan, detail surat belum menautkan berita acara.
        $this->actingAs($super)->get(route('surat-masuk.show', $siap))
            ->assertOk()
            ->assertDontSee(route('retensi.berita-acara', $usul));

        $tanggal = now()->subDays(2)->startOfDay();

        $this->actingAs($super)->patch(route('retensi.musnahkan', $usul), [
            'tanggal' => $tanggal->toDateString(),
            'petugas_id' => $petugas->id,
        ])->assertSessionHasNoErrors();

        $this->actingAs($super)->get(route('surat-masuk.show', $siap))
            ->assertOk()
            ->assertSee('Arsip fisik sudah dimusnahkan')
            ->assertSee($tanggal->translatedFormat('d F Y'))
            ->assertSee('oleh')
            ->assertSee($petugas->name)
            ->assertSee($usul->berita_acara_nomor)
            ->assertSee(route('retensi.berita-acara', $usul))
            ->assertSee('Lihat Berita Acara');

        // Tautan menuju dokumen berita acara yang dapat dibuka.
        $this->actingAs($super)->get(route('retensi.berita-acara', $usul))->assertOk();
    }

    public function test_menandai_sudah_dimusnahkan_mengeluarkan_arsip_dari_daftar_diarsipkan(): void
    {
        $super = User::factory()->super()->create();
        $petugas = User::factory()->admin()->create(['name' => 'Petugas Pemusnah']);
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();
        $this->actingAs($super)->patch(route('retensi.tetapkan', $usul));

        // Sebelum ditandai, arsip masih tampil di daftar Diarsipkan.
        $this->actingAs($super)->get(route('arsip.index'))->assertOk()->assertSee($siap->perihal);

        $tanggal = now()->subDay()->toDateString();

        $this->actingAs($super)->patch(route('retensi.musnahkan', $usul), [
            'tanggal' => $tanggal,
            'petugas_id' => $petugas->id,
        ])->assertRedirect(route('retensi.show', $usul))->assertSessionHas('ok');

        $usul->refresh();
        $this->assertSame('dimusnahkan', $usul->status);
        $this->assertTrue($usul->sudahDimusnahkan());
        $this->assertSame($tanggal, $usul->dimusnahkan_pada->toDateString());
        $this->assertSame($petugas->id, $usul->dimusnahkan_oleh);

        $siap->refresh();
        $this->assertSame('dimusnahkan', $siap->status);

        // Keluar dari daftar Diarsipkan, tetapi statusnya tetap tercatat.
        $this->actingAs($super)->get(route('arsip.index'))->assertOk()->assertDontSee($siap->perihal);

        $this->actingAs($super)
            ->get(route('surat-masuk.index', ['status' => 'dimusnahkan']))
            ->assertOk()
            ->assertSee($siap->perihal)
            ->assertSee('Dimusnahkan');

        $this->actingAs($super)
            ->get(route('retensi.show', $usul))
            ->assertOk()
            ->assertSee('Pemusnahan Tercatat')
            ->assertSee($petugas->name)
            ->assertSee($usul->dimusnahkan_pada->translatedFormat('d F Y'));

        $this->actingAs($super)
            ->get(route('retensi.berita-acara', $usul))
            ->assertOk()
            ->assertSee('dilaksanakan pada tanggal');

        // Tidak dapat ditandai dua kali.
        $this->actingAs($super)->patch(route('retensi.musnahkan', $usul), [
            'tanggal' => now()->toDateString(),
            'petugas_id' => $petugas->id,
        ])->assertSessionHas('err');

        $this->assertSame($tanggal, $usul->fresh()->dimusnahkan_pada->toDateString());
    }

    public function test_arsip_belum_dapat_ditandai_dimusnahkan_sebelum_berita_acara_ditetapkan(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();

        $this->actingAs($super)->patch(route('retensi.musnahkan', $usul), [
            'tanggal' => now()->toDateString(),
            'petugas_id' => $super->id,
        ])->assertSessionHas('err');

        $usul->refresh();
        $this->assertSame('draf', $usul->status);
        $this->assertNull($usul->dimusnahkan_pada);
        $this->assertSame('diarsipkan', $siap->fresh()->status);
    }

    public function test_tandai_dimusnahkan_mewajibkan_tanggal_dan_petugas(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();
        $this->actingAs($super)->patch(route('retensi.tetapkan', $usul));

        $this->actingAs($super)->patch(route('retensi.musnahkan', $usul), [])
            ->assertSessionHasErrors(['tanggal', 'petugas_id']);

        $this->actingAs($super)->patch(route('retensi.musnahkan', $usul), [
            'tanggal' => now()->addDay()->toDateString(),
            'petugas_id' => $super->id,
        ])->assertSessionHasErrors('tanggal');

        $usul->refresh();
        $this->assertSame('ditetapkan', $usul->status);
        $this->assertSame('diarsipkan', $siap->fresh()->status);
    }

    /**
     * Nomor USM unik lintas unit: bila unique index menolak nomor yang keburu
     * dipakai unit lain, usul disimpan ulang tanpa menggandakan item.
     */
    public function test_usul_musnah_diulang_saat_nomor_ditolak_unique_index(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));
        $percobaan = 0;

        UsulMusnah::creating(function () use (&$percobaan) {
            if (++$percobaan === 1) {
                throw $this->tolakanNomorUnik('usul_musnah.nomor');
            }
        });

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $percobaan);
        $this->assertSame(1, UsulMusnah::count());
        $this->assertSame(1, UsulMusnahItem::count());
        $this->assertStringStartsWith('USM/', UsulMusnah::firstOrFail()->nomor);
    }

    /** Nomor berita acara juga diulang bila unique index menolak nomornya. */
    public function test_berita_acara_diulang_saat_nomor_ditolak_unique_index(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();
        $percobaan = 0;

        UsulMusnah::updating(function () use (&$percobaan) {
            if (++$percobaan === 1) {
                throw $this->tolakanNomorUnik('usul_musnah.berita_acara_nomor');
            }
        });

        $this->actingAs($super)
            ->patch(route('retensi.tetapkan', $usul))
            ->assertRedirect(route('retensi.show', $usul));

        $usul->refresh();

        $this->assertSame(2, $percobaan);
        $this->assertSame('ditetapkan', $usul->status);
        $this->assertStringStartsWith('BA/', $usul->berita_acara_nomor);
    }

    /**
     * Nomor berita acara adalah nomor dokumen resmi: database menolak yang
     * ganda, sementara usul draf yang belum bernomor tetap boleh banyak.
     */
    public function test_nomor_berita_acara_tidak_boleh_ganda(): void
    {
        $super = User::factory()->super()->create();
        $siap = $this->arsip($super, 'aktif', 5, now()->subYears(6));

        $this->actingAs($super)->post(route('retensi.store'), [
            'ids' => [$siap->id],
            'tanggal' => now()->toDateString(),
        ]);

        $usul = UsulMusnah::firstOrFail();
        $this->actingAs($super)->patch(route('retensi.tetapkan', $usul));
        $nomor = $usul->fresh()->berita_acara_nomor;
        $this->assertNotNull($nomor);

        // Dua usul draf tanpa nomor berita acara tidak saling bentrok.
        foreach (['USM/9001/XII/2026', 'USM/9002/XII/2026'] as $draf) {
            UsulMusnah::create([
                'nomor' => $draf,
                'tanggal' => now()->toDateString(),
                'status' => 'draf',
                'dibuat_oleh' => $super->id,
            ]);
        }

        $this->expectException(UniqueConstraintViolationException::class);

        UsulMusnah::create([
            'nomor' => 'USM/9003/XII/2026',
            'tanggal' => now()->toDateString(),
            'berita_acara_nomor' => $nomor,
            'status' => 'draf',
            'dibuat_oleh' => $super->id,
        ]);
    }

    private function tolakanNomorUnik(string $kolom): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException(
            'sqlite',
            "insert into \"{$kolom}\" values (?)",
            [],
            new PDOException("UNIQUE constraint failed: {$kolom}"),
        );
    }

    /** Surat diarsipkan dengan salinan kebijakan retensi tertentu. */
    private function arsip(User $user, string $kategori, ?int $tahun, Carbon $diarsipkan): SuratMasuk
    {
        $klasifikasi = $this->klasifikasi();
        $klasifikasi->update(['retensi_kategori' => $kategori, 'retensi_tahun' => $tahun]);

        $surat = $this->suratMasuk($user, [
            'status' => 'diarsipkan',
            'klasifikasi_id' => $klasifikasi->id,
        ]);

        $berbatas = in_array($kategori, ['aktif', 'inaktif'], true) && $tahun !== null;

        $surat->update([
            'diarsipkan_pada' => $diarsipkan,
            'diarsipkan_oleh' => $user->id,
            'lokasi_arsip' => 'Lemari A',
            'retensi_kategori' => $kategori,
            'retensi_tahun' => $berbatas ? $tahun : null,
            'retensi_sampai' => $berbatas ? $diarsipkan->copy()->addYears($tahun)->toDateString() : null,
        ]);

        return $surat->fresh();
    }
}
