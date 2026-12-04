<?php

namespace Tests\Feature;

use App\Models\Penomoran;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

/**
 * Regresi temuan audit sebelum demonstrasi: status akhir yang bisa mundur dan
 * penghapusan data master yang menabrak foreign key (respons 500).
 */
class PerbaikanPraDemoTest extends TestCase
{
    use BuatData, RefreshDatabase;

    public function test_status_dimusnahkan_tidak_mundur_saat_tindak_lanjut_diubah(): void
    {
        $super = User::factory()->super()->create();
        $surat = $this->suratMasuk($super);
        $tujuan = $this->disposisi($surat, $super, [$this->unit('UMPEG')])->tujuan()->first();

        $surat->update(['status' => 'dimusnahkan']);

        $this->actingAs($super)
            ->patch(route('tujuan.status', $tujuan), ['status' => 'diproses'])
            ->assertSessionHasNoErrors();

        $this->assertSame('dimusnahkan', $surat->fresh()->status);
        $this->assertSame('diproses', $tujuan->fresh()->status_tindak_lanjut);
    }

    public function test_unit_kerja_dengan_riwayat_penomoran_tidak_dapat_dihapus(): void
    {
        $admin = User::factory()->admin()->create();
        $unit = $this->unit('UJI-NOMOR');

        Penomoran::create([
            'unit_id' => $unit->id,
            'jenis' => 'agenda',
            'tahun' => (int) now()->year,
            'terakhir' => 1,
        ]);

        $this->actingAs($admin)
            ->delete(route('unit-kerja.destroy', $unit))
            ->assertSessionHas('err');

        $this->assertDatabaseHas('unit_kerja', ['id' => $unit->id]);
    }

    public function test_unit_kerja_yang_menjadi_tujuan_register_tidak_dapat_dihapus(): void
    {
        $admin = User::factory()->admin()->create();
        $unit = $this->unit('UJI-TUJUAN');

        $surat = $this->suratMasuk($admin);
        $this->disposisi($surat, $admin, [$unit]);

        $this->actingAs($admin)
            ->delete(route('unit-kerja.destroy', $unit))
            ->assertSessionHas('err');

        $this->assertDatabaseHas('unit_kerja', ['id' => $unit->id]);
    }

    public function test_instansi_dengan_surat_terhapus_tidak_dapat_dihapus(): void
    {
        $admin = User::factory()->admin()->create();
        $surat = $this->suratMasuk($admin);

        $surat->delete();

        $this->actingAs($admin)
            ->delete(route('instansi.destroy', $surat->instansi))
            ->assertSessionHas('err');

        $this->assertDatabaseHas('instansi', ['id' => $surat->instansi_id]);
    }

    public function test_pengguna_dengan_surat_terhapus_dinonaktifkan_bukan_gagal(): void
    {
        $admin = User::factory()->admin()->create();
        $pencatat = User::factory()->super()->create();

        $surat = $this->suratMasuk($pencatat);
        $surat->delete();

        $this->actingAs($admin)
            ->delete(route('pengguna.destroy', $pencatat))
            ->assertRedirect()
            ->assertSessionHas('ok');

        $this->assertDatabaseHas('users', ['id' => $pencatat->id, 'aktif' => false]);
        $this->assertSoftDeleted($surat);
    }

    public function test_administrator_tidak_dapat_mengubah_peran_akun_sendiri(): void
    {
        $admin = User::factory()->admin()->create();
        $superRole = Role::firstOrCreate(['nama' => 'super']);

        $this->actingAs($admin)
            ->put(route('pengguna.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role_id' => $superRole->id,
                'unit_id' => $admin->unit_id,
                'aktif' => '1',
            ])
            ->assertSessionHas('err');

        $this->assertSame('admin', $admin->fresh()->role->nama);
    }
}
