<?php

namespace Tests\Feature;

use App\Models\SuratMasuk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuatData;
use Tests\TestCase;

/** Regresi tiga temuan prioritas tinggi hasil audit fitur. */
class PerbaikanAuditTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_pengguna_pembuat_register_dinonaktifkan_tanpa_error_500(): void
    {
        $admin = User::factory()->admin()->create();
        $pembuat = User::factory()->admin()->create();

        $surat = $this->suratMasuk($pembuat);
        $this->disposisi($surat, $pembuat, [$this->unit('UMPEG')]);

        $this->actingAs($admin)
            ->delete(route('pengguna.destroy', $pembuat))
            ->assertRedirect()
            ->assertSessionHas('ok');

        $this->assertDatabaseHas('users', ['id' => $pembuat->id, 'aktif' => false]);
        $this->assertDatabaseHas('disposisi', ['dibuat_oleh' => $pembuat->id]);
    }

    public function test_register_yang_sudah_dibatalkan_tetap_menahan_penghapusan_akun(): void
    {
        $admin = User::factory()->admin()->create();
        $pembuat = User::factory()->admin()->create();

        $surat = $this->suratMasuk($pembuat);
        $disposisi = $this->disposisi($surat, $pembuat, [$this->unit('UMPEG')]);
        $disposisi->delete();

        // Baris disposisi soft delete masih memiliki foreign key ke users.
        $this->actingAs($admin)
            ->delete(route('pengguna.destroy', $pembuat))
            ->assertSessionHas('ok');

        $this->assertDatabaseHas('users', ['id' => $pembuat->id, 'aktif' => false]);
    }

    public function test_status_diarsipkan_tidak_mundur_saat_tindak_lanjut_diubah(): void
    {
        $super = User::factory()->super()->create();
        $surat = $this->suratMasuk($super);
        $tujuan = $this->disposisi($surat, $super, [$this->unit('UMPEG')])->tujuan()->first();

        $surat->update([
            'status' => 'diarsipkan',
            'lokasi_arsip' => 'Lemari A',
            'diarsipkan_pada' => now(),
            'diarsipkan_oleh' => $super->id,
        ]);

        $this->actingAs($super)
            ->patch(route('tujuan.status', $tujuan), ['status' => 'diproses'])
            ->assertSessionHasNoErrors();

        $surat->refresh();
        $this->assertSame('diarsipkan', $surat->status);
        $this->assertSame('Lemari A', $surat->lokasi_arsip);
        $this->assertSame('diproses', $tujuan->fresh()->status_tindak_lanjut);
    }

    public function test_unggah_bukti_tidak_mengembalikan_status_surat_diarsipkan(): void
    {
        $super = User::factory()->super()->create();
        $surat = $this->suratMasuk($super);
        $tujuan = $this->disposisi($surat, $super, [$this->unit('UMPEG')])->tujuan()->first();

        $surat->update([
            'status' => 'diarsipkan',
            'lokasi_arsip' => 'Lemari B-1',
            'diarsipkan_pada' => now(),
            'diarsipkan_oleh' => $super->id,
        ]);

        $this->actingAs($super)->post(route('tujuan.bukti', $tujuan), [
            'bukti' => UploadedFile::fake()->create('bukti.pdf', 120, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertSame('diarsipkan', $surat->fresh()->status);
    }

    public function test_surat_terhapus_tampil_di_arsip_terhapus_dan_dapat_dipulihkan(): void
    {
        $super = User::factory()->super()->create();
        $surat = $this->suratMasuk($super);

        $this->actingAs($super)
            ->delete(route('surat-masuk.destroy', $surat))
            ->assertRedirect(route('surat-masuk.index'));
        $this->assertSoftDeleted($surat);

        $this->actingAs($super)
            ->get(route('surat-masuk.sampah'))
            ->assertOk()
            ->assertSee('Arsip Terhapus')
            ->assertSee($surat->no_agenda)
            ->assertSee($surat->perihal);

        $this->actingAs($super)
            ->patch(route('surat-masuk.pulihkan', $surat))
            ->assertRedirect(route('surat-masuk.show', $surat))
            ->assertSessionHas('ok');

        $this->assertNotSoftDeleted($surat);
        $this->actingAs($super)->get(route('surat-masuk.show', $surat))->assertOk();
    }

    public function test_surat_terhapus_dapat_dihapus_permanen_dari_arsip_terhapus(): void
    {
        $super = User::factory()->super()->create();
        $surat = $this->suratMasuk($super);

        $this->actingAs($super)->delete(route('surat-masuk.destroy', $surat));

        $this->actingAs($super)
            ->get(route('surat-masuk.hapus-permanen.form', $surat))
            ->assertOk()
            ->assertSee($surat->no_agenda);

        $this->actingAs($super)
            ->delete(route('surat-masuk.hapus-permanen', $surat), ['konfirmasi' => $surat->no_agenda])
            ->assertRedirect(route('surat-masuk.sampah'));

        $this->assertNull(SuratMasuk::withTrashed()->find($surat->id));
    }

    public function test_pulihkan_surat_yang_tidak_terhapus_ditolak(): void
    {
        $super = User::factory()->super()->create();
        $surat = $this->suratMasuk($super);

        $this->actingAs($super)
            ->patch(route('surat-masuk.pulihkan', $surat))
            ->assertRedirect()
            ->assertSessionHas('err');

        $this->assertNotSoftDeleted($surat);
    }
}
